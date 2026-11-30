<?php

declare(strict_types=1);

namespace App\Modules\Correspondence\Services;

use App\Models\User;
use App\Modules\Correspondence\Models\Correspondence;
use App\Modules\Documents\Services\ScannerStagingService;
use Illuminate\Http\UploadedFile;

/** Public boundary: prepare an incoming-letter form without registering or finalizing a letter. */
final class IncomingLetterPreparationService
{
    public function canPrepare(User $user): bool
    {
        return app(CorrespondenceAccessService::class)->canCreateType(Correspondence::TYPE_INCOMING, $user);
    }

    public function prepare(User $user, UploadedFile $document): string
    {
        abort_unless($this->canPrepare($user), 403);
        $token = app(ScannerStagingService::class)->stagePdf($user, $document);

        return route('correspondence.create', ['prepared_pdf' => $token]);
    }
}
