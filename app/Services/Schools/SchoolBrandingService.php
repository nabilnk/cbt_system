<?php

namespace App\Services\Schools;

use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class SchoolBrandingService
{
    public function update(
        School $school,
        string $name,
        string $appName,
        ?UploadedFile $logo = null,
        bool $removeLogo = false
    ): void {
        $disk = Storage::disk('local');

        $newPath = null;

        if ($logo !== null) {
            $newPath = $logo->store(
                'school-branding/'.$school->id,
                'local'
            );

            if ($newPath === false) {
                throw new RuntimeException(
                    'Logo gagal disimpan.'
                );
            }
        }

        try {
            $oldPath = DB::transaction(
                function () use (
                    $school,
                    $name,
                    $appName,
                    $newPath,
                    $removeLogo
                ) {
                    $record = School::query()
                        ->lockForUpdate()
                        ->findOrFail($school->id);

                    $previous = $record->logo_path;

                    $record->name = $name;
                    $record->app_name = $appName;

                    if ($newPath !== null) {
                        $record->logo_path = $newPath;
                    } elseif ($removeLogo) {
                        $record->logo_path = null;
                    }

                    $record->save();

                    return $previous !== $record->logo_path
                        ? $previous
                        : null;
                }
            );
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $disk->delete($newPath);
            }

            throw $exception;
        }

        if (
            $oldPath !== null
            && str_starts_with(
                $oldPath,
                'school-branding/'.$school->id.'/'
            )
        ) {
            try {
                $disk->delete($oldPath);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}