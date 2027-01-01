<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminMedia\Http\Controllers;

use Dskripchenko\LaravelAdminMedia\Exceptions\InfectedUpload;
use Dskripchenko\LaravelAdminMedia\Exceptions\ScannerUnavailable;
use Dskripchenko\LaravelAdminMedia\Services\MediaService;
use Dskripchenko\LaravelApi\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The upload of the media library: the `media` controller of the panel's API.
 *
 * AdminMediaPlugin::apiControllers() serves it on `POST /api/admin/media/upload`
 * behind the `admin.media.upload` permission. The body is form-data.
 */
final class UploadController extends ApiController
{
    public function __construct(private readonly MediaService $service) {}

    /**
     * @input file $file The file to store, a single one.
     * @input string ?$collection The collection it goes into (`default` when absent).
     * @input string ?$responsive_set The set of `admin-media.responsive_sets` whose variants are made at once.
     * @input string ?$alt
     * @input string ?$title
     * @input string ?$description
     * @input array ?$tags
     *
     * @output object $payload
     * @output object $payload.media The stored file with its variants.
     *
     * @security AdminSession
     *
     * @response 200 {SuccessResponse}
     * @response 403 {ForbiddenErrorResponse} The person lacks `admin.media.upload`
     * @response 422 {ValidationErrorResponse} The file is missing, too big, not of an allowed type, or refused by the scanner
     * @response 503 {GenericMessageResponse} The scanner could not be reached and `on_error` is `refuse`
     */
    public function upload(Request $request): JsonResponse
    {
        $maxMb = (int) config('admin-media.max_size_mb', 50);
        $allowed = (array) config('admin-media.allowed_mimes', []);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.($maxMb * 1024)],
            'collection' => ['nullable', 'string', 'max:64'],
            'responsive_set' => ['nullable', 'string', 'max:64'],
            'alt' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:64'],
        ]);

        $file = $request->file('file');
        if ($file === null) {
            return $this->error([
                'errorKey' => 'file_missing',
                'message' => 'File is required',
            ], 422);
        }

        if ($allowed !== [] && ! in_array($file->getMimeType(), $allowed, true)) {
            return $this->error([
                'errorKey' => 'unsupported_mime',
                'message' => 'MIME type '.$file->getMimeType().' is not allowed',
            ], 422);
        }

        $extra = array_filter([
            'alt' => $data['alt'] ?? null,
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'tags' => $data['tags'] ?? null,
            'uploader_id' => $request->user()?->getKey(),
        ], fn ($v) => $v !== null);

        try {
            $media = $this->service->upload(
                $file,
                $data['collection'] ?? null,
                $data['responsive_set'] ?? null,
                $extra,
            );
        } catch (InfectedUpload $e) {
            return $this->error([
                'errorKey' => 'infected',
                'message' => __('Файл отклонён антивирусом: :threat', ['threat' => $e->threat]),
            ], 422);
        } catch (ScannerUnavailable) {
            return $this->error([
                'errorKey' => 'scanner_unavailable',
                'message' => __('Файл не удалось проверить антивирусом, попробуйте позже'),
            ], 503);
        }

        return $this->success(['media' => $media->loadMissing('variants')->toArray()]);
    }
}
