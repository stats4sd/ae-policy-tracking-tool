<?php

namespace App\Http\Controllers;

use App\Filament\App\Resources\Imports\ImportResource;
use App\Imports\Upload\ChunkedUploads;
use App\Models\Assessment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** The requests of the browser upload of a project file (spec 6.1): begin, one request for each piece, finish. */
class ImportUploadController extends Controller
{
    public function __construct(private readonly ChunkedUploads $uploads) {}

    public function begin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'assessment_id' => ['required', 'integer', 'exists:assessments,id'],
            'format' => ['required', 'string', 'max:30'],
            'filename' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        return $this->respond(fn () => $this->uploads->begin(
            $request->user(), Assessment::findOrFail($data['assessment_id']), $data['format'], $data['filename'], (int) $data['size'],
        ));
    }

    public function chunk(Request $request, string $upload, int $index): JsonResponse
    {
        return $this->respond(function () use ($request, $upload, $index): array {
            $this->uploads->chunk($request->user(), $upload, $index, $request->getContent());

            return ['received' => $index];
        });
    }

    public function finish(Request $request, string $upload): JsonResponse
    {
        return $this->respond(function () use ($request, $upload): array {
            $import = $this->uploads->finish($request->user(), $upload);

            return [
                'import_id' => $import->id,
                'url' => ImportResource::getUrl('view', ['record' => $import], panel: 'app', tenant: $import->assessment),
            ];
        });
    }

    public function abort(Request $request, string $upload): JsonResponse
    {
        return $this->respond(function () use ($request, $upload): array {
            $this->uploads->abort($request->user(), $upload);

            return ['aborted' => true];
        });
    }

    /** @param  callable(): array<string, mixed>  $do */
    private function respond(callable $do): JsonResponse
    {
        try {
            return response()->json($do());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
