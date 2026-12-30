<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\Services\EventCreator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Guarda una foto de "vista del escenario" que sube el mapeador de deboletoadmin,
 * igual que el banner de los eventos (EventCreator::storeImage) pero en su propia
 * carpeta. El admin firma cada envío con el secreto de la vista previa
 * (MAP_PREVIEW_SECRET), así el endpoint no necesita sesión.
 */
class StageViewUploadController extends Controller
{
    private const MAX_AGE_SECONDS = 300;

    public function __invoke(Request $request, EventCreator $images): JsonResponse
    {
        abort_unless($this->authorized($request), 403);

        $request->validate([
            'imagen' => [
                'required', 'file', 'mimes:webp,png,jpg,jpeg', 'max:4096',
                // Revisa el contenido, no solo la extensión o el tipo declarado.
                function (string $attribute, $file, \Closure $fail): void {
                    $size = @getimagesize($file->getPathname());
                    if ($size === false || ! in_array($size[2], [IMAGETYPE_WEBP, IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                        $fail('El archivo no es una imagen válida.');
                    }
                },
            ],
        ]);

        $directory = config('boxoffice.stage_view_images_dir');
        $name = $images->storeImage($request->file('imagen'), $directory);

        return response()->json([
            'file' => $name,
            'url' => Storage::disk(config('boxoffice.images_disk'))->url($directory.'/'.$name),
        ], 201);
    }

    public static function signature(int $expires, string $fileSha256): string
    {
        return hash_hmac('sha256', 'vista.'.$expires.'.'.$fileSha256, (string) config('services.map_preview.secret'));
    }

    /**
     * Sin secreto configurado solo se permite en el entorno local, como la vista previa.
     */
    private function authorized(Request $request): bool
    {
        if ((string) config('services.map_preview.secret') === '') {
            return app()->environment('local');
        }

        $expires = (int) $request->header('X-Expires', '0');
        $now = now()->timestamp;
        if ($expires < $now || $expires > $now + self::MAX_AGE_SECONDS) {
            return false;
        }

        $file = $request->file('imagen');
        if (! $file || ! $file->isValid()) {
            return false;
        }

        return hash_equals(self::signature($expires, hash_file('sha256', $file->getPathname())), (string) $request->header('X-Signature', ''));
    }
}
