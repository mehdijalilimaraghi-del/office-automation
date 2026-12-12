<?php

namespace App\Modules\Sales\Tax;

use App\Core\Audit\Services\AuditService;
use App\Models\User;
use App\Modules\Sales\Models\SalesDocument;
use App\Modules\Sales\Models\TaxDispatch;
use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Services\InvoiceReferenceService;
use App\Modules\Sales\Services\TaxCredentialValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TaxOutbox
{
    public function __construct(private TaxAccess $access, private TaxGateway $client, private TaxInvoiceMapper $mapper) {}

    public function prepare(SalesDocument $document, User $actor, int $revision): TaxDispatch
    {
        abort_unless($this->access->allowed($actor, 'send'), 403);

        return DB::transaction(function () use ($document, $actor, $revision) {
            $profile = TaxProfile::lockForUpdate()->findOrFail(1);
            $doc = app(InvoiceReferenceService::class)->lock($document->id);
            abort_if($doc->revision !== $revision, 409, 'نسخهٔ فاکتور تغییر کرده است.');
            abort_unless($doc->kind === 'invoice' && $doc->status === 'approved', 409, 'فاکتور باید تأیید نهایی شده باشد.');
            if ($existing = TaxDispatch::where('document_id', $doc->id)->first()) {
                return $existing;
            }
            $this->signerReady($profile);
            if (! $profile->memory_id) {
                throw ValidationException::withMessages(['tax' => 'حافظهٔ مالیاتی تنظیم نشده است.']);
            }
            $sequence = DB::table('sales_tax_sequences')->where('memory_id', $profile->memory_id)->lockForUpdate()->first();
            if (! $sequence || $sequence->next_serial > 1099511627775) {
                throw ValidationException::withMessages(['tax' => 'شمارهٔ شروع سریال مالیاتی را در تنظیمات تعیین کنید.']);
            }
            $serial = (int) $sequence->next_serial;
            $at = now()->toImmutable();
            $payload = $this->mapper->map($doc, $profile->memory_id, $serial, $at);
            $dispatch = TaxDispatch::create(['document_id' => $doc->id, 'created_by' => $actor->id, 'document_revision' => $doc->revision, 'memory_id' => $profile->memory_id, 'serial' => $serial, 'request_uid' => (string) Str::uuid(), 'tax_id' => $payload['header']['taxid'], 'payload' => $payload, 'payload_hash' => hash('sha256', TaxJose::json($payload)), 'status' => 'prepared', 'issued_at' => $at]);
            DB::table('sales_tax_sequences')->where('memory_id', $profile->memory_id)->update(['next_serial' => $serial + 1, 'updated_at' => now()]);
            app(AuditService::class)->record('sales.tax.prepared', $dispatch, null, ['tax_id' => $dispatch->tax_id, 'document_revision' => $doc->revision]);

            return $dispatch;
        });
    }

    public function send(TaxDispatch $dispatch, User $actor): TaxDispatch
    {
        abort_unless($this->access->allowed($actor, 'send'), 403);
        [$row,$profile] = DB::transaction(function () use ($dispatch) {
            $profile = TaxProfile::lockForUpdate()->findOrFail(1);
            $doc = app(InvoiceReferenceService::class)->lock($dispatch->document_id);
            $row = TaxDispatch::lockForUpdate()->findOrFail($dispatch->id);
            abort_unless($row->status === 'prepared', 409, 'این درخواست قبلاً ارسال شده یا در انتظار تعیین نتیجه است؛ استعلام کنید.');
            $this->signerReady($profile);
            abort_unless($profile->memory_id === $row->memory_id, 409, 'حافظهٔ فعال با درخواست ثبت‌شده متفاوت است.');
            abort_unless($doc->id === $row->document_id, 409);
            abort_unless($doc->status === 'approved' && $doc->revision === $row->document_revision, 409);
            abort_unless(hash_equals($row->payload_hash, hash('sha256', TaxJose::json($row->payload))), 409, 'محتوای درخواست با نسخهٔ ثبت‌شده سازگار نیست.');
            app(InvoiceReferenceService::class)->assertReady($doc, $row->issued_at);
            $row->update(['status' => 'sending', 'sent_at' => now(), 'attempts' => $row->attempts + 1, 'error_code' => null, 'next_inquiry_at' => now()->addSeconds(30)]);

            return [$row, $profile];
        });
        try {
            $response = $this->client->submit($profile, $row->request_uid, $row->payload);
            $ack = collect($response['result'] ?? [])->first(fn ($item) => is_array($item) && ($item['uid'] ?? null) === $row->request_uid);
            $reference = $ack['referenceNumber'] ?? null;
            $row->update(['status' => is_string($reference) && $reference !== '' ? 'pending' : 'uncertain', 'reference_number' => is_string($reference) ? mb_substr($reference, 0, 100) : null, 'receipt' => $response, 'error_code' => is_string($reference) && $reference !== '' ? null : 'acknowledgement_unmatched']);
        } catch (TaxTransportException $e) {
            $row->update(['status' => $e->submissionMayHaveOccurred ? 'uncertain' : 'prepared', 'error_code' => $e->submissionMayHaveOccurred ? 'submission_uncertain' : 'preflight_failed', 'next_inquiry_at' => $e->submissionMayHaveOccurred ? now()->addSeconds(30) : null]);
        } catch (\Throwable) {
            $row->update(['status' => 'uncertain', 'error_code' => 'submission_uncertain', 'next_inquiry_at' => now()->addSeconds(30)]);
        }
        app(AuditService::class)->record('sales.tax.submission', $row, null, ['status' => $row->status, 'request_uid' => $row->request_uid]);

        return $row->fresh();
    }

    public function inquire(TaxDispatch $dispatch, ?User $actor = null): TaxDispatch
    {
        if ($actor) {
            abort_unless($this->access->allowed($actor, 'inquire'), 403);
        }
        $claim = DB::transaction(function () use ($dispatch) {
            $profile = TaxProfile::lockForUpdate()->findOrFail(1);
            app(InvoiceReferenceService::class)->lock($dispatch->document_id);
            $row = TaxDispatch::lockForUpdate()->findOrFail($dispatch->id);
            if (($row->last_inquired_at && $row->last_inquired_at->greaterThan(now()->subSeconds(10))) || ! $row->sent_at || $row->sent_at->greaterThan(now()->subSeconds(10)) || ($row->inquiry_locked_until && $row->inquiry_locked_until->isFuture())) {
                return null;
            }
            if (! in_array($row->status, ['sending', 'pending', 'uncertain', 'not_found', 'registered'], true)) {
                return null;
            }
            $profile->memory_id = $row->memory_id;
            $row->update(['inquiry_locked_until' => now()->addMinutes(2), 'last_inquired_at' => now(), 'inquiry_attempts' => $row->inquiry_attempts + 1]);

            return [$row, $profile];
        });
        if (! $claim) {
            return $dispatch->fresh();
        }[$row,$profile] = $claim;
        if ($row->status === 'registered') {
            return $this->buyerReaction($row, $profile);
        }
        try {
            $response = $this->client->inquiry($profile, $row->request_uid, $row->issued_at->subDay(), now()->addMinute());
            $item = collect($response)->first(fn ($item) => is_array($item) && ($item['uid'] ?? null) === $row->request_uid && ($item['fiscalId'] ?? null) === $row->memory_id);
            $status = $item['status'] ?? null;
            $mapped = ['SUCCESS' => 'registered', 'FAILED' => 'rejected', 'IN_PROGRESS' => 'pending', 'TIMEOUT' => 'tax_timeout', 'NOT_FOUND' => 'not_found'][$status] ?? 'uncertain';
            $row->fill(['status' => $mapped, 'receipt' => $item ?? $response, 'error_code' => $mapped === 'uncertain' ? 'inquiry_unmatched' : null, 'reference_number' => isset($item['referenceNumber']) ? mb_substr((string) $item['referenceNumber'], 0, 100) : $row->reference_number]);
        } catch (\Throwable) {
            $row->error_code = 'inquiry_failed';
        }
        $terminal = in_array($row->status, ['registered', 'rejected', 'tax_timeout'], true);
        $row->next_inquiry_at = $row->status === 'registered' ? now()->addMinutes(15) : ($terminal ? null : now()->addMinutes(min(60, max(1, $row->inquiry_attempts * 2))));
        $row->inquiry_locked_until = null;

        return $this->completeInquiry($row);
    }

    private function buyerReaction(TaxDispatch $row, TaxProfile $profile): TaxDispatch
    {
        try {
            $response = $this->client->buyerStatus($profile, $row->tax_id);
            $item = collect($response)->first(fn ($item) => is_array($item) && ($item['taxId'] ?? null) === $row->tax_id);
            $status = $item['invoiceStatus'] ?? null;
            if (! $item || ! empty($item['error']) || ! in_array($status, ['REJECTED', 'APPROVED', 'SYSTEMIC_APPROVED', 'IMPOSSIBLE_REACTION', 'AWAITING_REACTION', 'NO_NEED_REACTION', 'CANCELED'], true)) {
                throw new \RuntimeException('Unmatched buyer inquiry.');
            }
            if (in_array($status, InvoiceReferenceService::ACCEPTED, true) && in_array($row->document->invoice_subject, ['correction', 'return'], true) && ! $row->reference_accepted_at) {
                $row->reference_accepted_at = now();
            }
            $row->buyer_status = $status;
            $row->buyer_receipt = $item;
            $row->error_code = null;
        } catch (\Throwable) {
            $row->error_code = 'buyer_inquiry_failed';
        }
        $row->next_inquiry_at = $row->buyer_status && $row->buyer_status !== 'AWAITING_REACTION' ? null : now()->addMinutes(15);
        $row->inquiry_locked_until = null;

        return $this->completeInquiry($row);
    }

    private function completeInquiry(TaxDispatch $row): TaxDispatch
    {
        $changes = $row->getDirty();

        return DB::transaction(function () use ($row, $changes) {
            app(InvoiceReferenceService::class)->lock($row->document_id);
            $current = TaxDispatch::lockForUpdate()->findOrFail($row->id);
            if ($current->inquiry_attempts !== $row->inquiry_attempts || ! $current->inquiry_locked_until) {
                return $current;
            }
            $current->update($changes);

            return $current->fresh();
        });
    }

    private function signerReady(TaxProfile $profile): void
    {
        if ($profile->signer_mode !== 'uploaded_key' || ! $profile->certificate_pem || ! $profile->private_key) {
            throw ValidationException::withMessages(['tax' => 'گواهی و کلید خصوصی مسیر PHP را در تنظیمات مالیاتی ثبت کنید.']);
        }
        app(TaxCredentialValidator::class)->inspect($profile->certificate_pem, $profile->private_key, $profile->key_password);
    }

    public function poll(int $limit = 20): int
    {
        $rows = TaxDispatch::whereIn('status', ['sending', 'pending', 'uncertain', 'not_found', 'registered'])->whereNotNull('next_inquiry_at')->where('next_inquiry_at', '<=', now())->orderBy('next_inquiry_at')->limit(min(100, max(1, $limit)))->get();
        foreach ($rows as $row) {
            $this->inquire($row);
        }

        return $rows->count();
    }
}
