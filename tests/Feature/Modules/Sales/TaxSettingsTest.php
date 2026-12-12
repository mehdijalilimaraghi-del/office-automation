<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Audit\Models\AuditLog;
use App\Core\Permissions\Models\Permission;
use App\Core\Roles\Models\Role;
use App\Models\User;
use App\Modules\Sales\Models\TaxProfile;
use App\Modules\Sales\Services\TaxCredentialValidator;
use App\Modules\Sales\Tax\TaxApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaxSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['status' => 'active']);
        $permission = Permission::firstOrCreate(['code' => 'settings.manage'], ['name' => 'Settings']);
        $role = Role::create(['name' => 'Tax configuration admin', 'code' => 'TAX_SETTINGS_TEST', 'is_active' => true]);
        $role->permissions()->attach($permission->id, ['scope' => 'organization']);
        $this->admin->roles()->attach($role);
        [$cert,$key] = $this->pair();
        TaxProfile::find(1)->update(['memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'private_key' => $key, 'certificate_pem' => $cert, 'key_password' => 'test-password']);
    }

    private function data(): array
    {
        return ['revision' => 1, 'memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'sender_ids' => [$this->admin->id], 'inquirer_ids' => []];
    }

    public function test_admin_can_save_metadata_and_stale_changes_are_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('sales.tax.settings.save'), $this->data())->assertSessionHasNoErrors();
        $profile = TaxProfile::findOrFail(1);
        $this->assertSame('ABC123', $profile->memory_id);
        $this->assertSame(2, $profile->revision);
        $this->post(route('sales.tax.settings.save'), $this->data())->assertStatus(409);
    }

    public function test_ordinary_user_cannot_configure_tax_signing(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $this->actingAs($user)->post(route('sales.tax.settings.save'), $this->data())->assertForbidden();
        $this->assertSame(1, TaxProfile::findOrFail(1)->revision);
    }

    public function test_private_key_upload_requires_https(): void
    {
        $data = $this->data();
        $data['signer_mode'] = 'uploaded_key';
        [$certificate,$key] = $this->pair();
        $data['certificate_file'] = UploadedFile::fake()->createWithContent('certificate.pem', $certificate);
        $data['private_key_file'] = UploadedFile::fake()->createWithContent('private.pem', $key);
        $data['tax_key_password'] = 'test-password';
        $this->actingAs($this->admin)->post(route('sales.tax.settings.save'), $data)->assertSessionHasErrors(['certificate_file' => 'بارگذاری کلید امضا فقط از طریق اتصال HTTPS مجاز است.']);
        $this->assertSame(1, TaxProfile::findOrFail(1)->revision);
    }

    public function test_keys_are_encrypted_and_never_serialized(): void
    {
        $profile = TaxProfile::findOrFail(1);
        $profile->update(['private_key' => 'synthetic-private-key', 'key_password' => 'synthetic-password', 'certificate_pem' => 'synthetic-certificate']);
        $profile->refresh();
        $this->assertStringNotContainsString('synthetic-private-key', $profile->getRawOriginal('private_key'));
        $this->assertSame('synthetic-private-key', $profile->private_key);
        foreach (['private_key', 'key_password', 'certificate_pem'] as $field) {
            $this->assertArrayNotHasKey($field, $profile->toArray());
            $this->assertArrayNotHasKey($field, $profile->publicConfiguration());
        }
        $this->assertTrue($profile->publicConfiguration()['has_uploaded_key']);
    }

    private function pair(string $password = 'test-password'): array
    {
        $file = tempnam(sys_get_temp_dir(), 'tax-test-');
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n");
        try {
            $options = ['config' => $file, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
            $key = openssl_pkey_new($options);
            $this->assertNotFalse($key);
            $csr = openssl_csr_new(['commonName' => 'Synthetic local test only'], $key, $options);
            $this->assertNotFalse($csr);
            $cert = openssl_csr_sign($csr, null, $key, 1, $options);
            $this->assertNotFalse($cert);
            openssl_x509_export($cert, $certificate);
            openssl_pkey_export($key, $private, $password, $options);

            return [$certificate, $private];
        } finally {
            unlink($file);
        }
    }

    public function test_https_upload_checks_pair_encrypts_secrets_and_keeps_them_on_metadata_save(): void
    {
        [$certificate,$key] = $this->pair();
        $metadata = app(TaxCredentialValidator::class)->inspect($certificate, $key, 'test-password');
        $this->assertSame('local_pair_only', $metadata['check']);
        $data = $this->data();
        $data['signer_mode'] = 'uploaded_key';
        $data['certificate_file'] = UploadedFile::fake()->createWithContent('certificate.pem', $certificate);
        $data['private_key_file'] = UploadedFile::fake()->createWithContent('private.pem', $key);
        $data['tax_key_password'] = 'test-password';
        $this->actingAs($this->admin)->post('https://localhost/sales/settings/tax', $data)->assertSessionHasNoErrors();
        $profile = TaxProfile::findOrFail(1);
        $this->assertSame($key, $profile->private_key);
        $this->assertSame('test-password', $profile->key_password);
        $this->assertStringNotContainsString('PRIVATE KEY', $profile->getRawOriginal('private_key'));
        $data = $this->data();
        $data['revision'] = 2;
        $data['signer_mode'] = 'uploaded_key';
        $this->post('https://localhost/sales/settings/tax', $data)->assertSessionHasNoErrors();
        $this->assertSame($key, $profile->fresh()->private_key);
        $this->assertSame(0, AuditLog::where('new_values', 'like', '%PRIVATE KEY%')->count());
    }

    public function test_password_is_not_flashed_when_validation_fails(): void
    {
        $data = $this->data();
        $data['memory_id'] = 'bad';
        $data['tax_key_password'] = 'do-not-flash';
        $this->actingAs($this->admin)->from('/sales/settings/tax')->post(route('sales.tax.settings.save'), $data)->assertSessionHasErrors('memory_id');
        $this->assertArrayNotHasKey('tax_key_password', session()->getOldInput());
    }

    public function test_invalid_certificate_pair_is_a_validation_error(): void
    {
        $this->expectException(ValidationException::class);
        app(TaxCredentialValidator::class)->inspect('invalid-certificate', 'invalid-key', null);
    }

    public function test_inactive_sender_and_memory_change_without_replacing_key_are_rejected(): void
    {
        $user = User::factory()->create(['status' => 'inactive']);
        $data = $this->data();
        $data['sender_ids'] = [$user->id];
        $this->actingAs($this->admin)->post(route('sales.tax.settings.save'), $data)->assertSessionHasErrors('sender_ids');
        $data = $this->data();
        $data['memory_id'] = 'DEF456';
        $this->post(route('sales.tax.settings.save'), $data)->assertSessionHasErrors('certificate_file');
    }

    public function test_connection_check_is_read_only_and_does_not_send_an_invoice(): void
    {
        [$certificate,$key] = $this->pair();
        TaxProfile::find(1)->update(['memory_id' => 'ABC123', 'signer_mode' => 'uploaded_key', 'private_key' => $key, 'certificate_pem' => $certificate, 'key_password' => 'test-password']);
        Http::preventStrayRequests();
        Http::fake([TaxApiClient::BASE.'nonce' => Http::response(['nonce' => 'synthetic-challenge']), TaxApiClient::BASE.'fiscal-information*' => Http::response(['nameTrade' => 'Synthetic organization', 'fiscalStatus' => 'ACTIVE'])]);
        $this->actingAs($this->admin)->post(route('sales.tax.settings.check'))->assertSessionHasNoErrors()->assertSessionHas('tax_connection_check');
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_uploaded_files_cannot_reference_server_files(): void
    {
        $this->expectException(ValidationException::class);
        app(TaxCredentialValidator::class)->inspect('file:///private/certificate.pem', 'file:///private/key.pem', null);
    }

    public function test_serial_counter_cannot_be_rewound(): void
    {
        $data = $this->data();
        $data['next_serial'] = 50;
        $this->actingAs($this->admin)->post(route('sales.tax.settings.save'), $data)->assertSessionHasNoErrors();
        $data['revision'] = 2;
        $data['next_serial'] = 49;
        $this->post(route('sales.tax.settings.save'), $data)->assertSessionHasErrors('next_serial');
        $this->assertSame(50, (int) DB::table('sales_tax_sequences')->where('memory_id', 'ABC123')->value('next_serial'));
    }

    public function test_key_password_whitespace_is_preserved_exactly(): void
    {
        [$certificate,$key] = $this->pair(' test-password ');
        $data = $this->data();
        $data['certificate_file'] = UploadedFile::fake()->createWithContent('certificate.pem', $certificate);
        $data['private_key_file'] = UploadedFile::fake()->createWithContent('private.pem', $key);
        $data['tax_key_password'] = ' test-password ';
        $this->actingAs($this->admin)->post('https://localhost/sales/settings/tax', $data)->assertSessionHasNoErrors();
        $this->assertSame(' test-password ', TaxProfile::find(1)->key_password);
    }

    public function test_configuration_page_never_returns_secrets(): void
    {
        if (getenv('OFFICE_SALES_UI_ORIGIN')) {
            URL::forceRootUrl(getenv('OFFICE_SALES_UI_ORIGIN'));
        }
        $profile = TaxProfile::findOrFail(1);
        $profile->update(['private_key' => 'synthetic-secret', 'key_password' => 'synthetic-password']);
        $response = $this->actingAs($this->admin)->get(route('sales.tax.settings'));
        $response->assertOk()->assertInertia(fn ($page) => $page->component('Sales/TaxSettings')->missing('profile.private_key')->missing('profile.key_password')->where('profile.has_uploaded_key', true));
        $this->assertStringNotContainsString('synthetic-secret', $response->getContent());
        if ($dir = getenv('OFFICE_SALES_UI_DIR')) {
            file_put_contents($dir.'/tax-settings.html', $response->getContent());
        }
    }

    public function test_der_certificate_upload_is_normalized_before_encrypted_storage(): void
    {
        [$certificate,$key] = $this->pair();
        $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s+/', '', $certificate), true);
        $data = $this->data();
        $data['certificate_file'] = UploadedFile::fake()->createWithContent('certificate.cer', $der);
        $data['private_key_file'] = UploadedFile::fake()->createWithContent('private.pem', $key);
        $data['tax_key_password'] = 'test-password';
        $this->actingAs($this->admin)->post('https://localhost/sales/settings/tax', $data)->assertSessionHasNoErrors();
        $stored = TaxProfile::find(1)->certificate_pem;
        $this->assertStringStartsWith('-----BEGIN CERTIFICATE-----', $stored);
        $this->assertSame(openssl_x509_fingerprint($certificate, 'sha256'), openssl_x509_fingerprint($stored, 'sha256'));
    }
}
