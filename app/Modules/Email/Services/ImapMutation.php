<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use Illuminate\Validation\ValidationException;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

/** Never use library move/delete fallbacks: they can expunge unrelated flagged mail. */
final class ImapMutation
{
    public function delete(ImapProtocol $protocol, int $uid, ?string $trash): void
    {
        $capabilities = array_map('strtoupper', $protocol->getCapabilities()->validatedData());
        if ($trash !== null && in_array('MOVE', $capabilities, true)) {
            $protocol->requestAndResponse('UID MOVE', [(string) $uid, $protocol->escapeString($trash)], true)->validate();

            return;
        }
        if (! in_array('UIDPLUS', $capabilities, true)) {
            throw ValidationException::withMessages(['mailbox' => 'سرور ایمیل حذف هدفمند را پشتیبانی نمی‌کند؛ هیچ پیامی حذف نشد.']);
        }
        if ($trash !== null) {
            $protocol->copyMessage($trash, $uid)->validate();
        }
        $protocol->store(['\Deleted'], $uid)->validate();
        $protocol->requestAndResponse('UID EXPUNGE', [(string) $uid], true)->validate();
    }
}
