<?php
declare(strict_types=1);
namespace App\Http\Controllers\Admin;

use App\Enums\MediaType;
use App\Exceptions\MediaInUseException;
use App\Exceptions\MediaUploadException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadLibraryMediaRequest;
use App\Http\Resources\MediaAssetResource;
use App\Models\MediaAsset;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaLibraryController extends Controller
{
    public function __construct(private readonly MediaService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = MediaAsset::query()
            ->withCount(['attachments', 'categories'])
            ->latest();

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            // Match every entered word, in any order, across filename and
            // description. LOWER keeps behaviour consistent between the
            // production PostgreSQL database and the SQLite test suite.
            $terms = preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $term) {
                $pattern = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q
                    ->whereRaw("LOWER(original_filename) LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(alt_text, '')) LIKE ? ESCAPE '\\'", [$pattern]));
            }
        }
        if ($request->boolean('unused')) {
            // Decision: `having('attachments_count', 0)` on the withCount alias works
            // on MySQL/Postgres but SQLite rejects a HAVING clause that isn't tied to
            // an aggregate/GROUP BY on the query it wraps for pagination's count
            // subquery ("HAVING clause on a non-aggregate query"). whereDoesntHave
            // is portable across all three drivers and reads just as clearly.
            $query->whereDoesntHave('attachments')->whereDoesntHave('categories');
        }

        $page = $query->paginate(24);
        // Expose usage_count = attachments_count + categories_count
        $page->getCollection()->transform(function ($a) {
            $a->usage_count = $a->attachments_count + $a->categories_count;
            return $a;
        });

        return response()->json([
            'data' => MediaAssetResource::collection($page->items()),
            'meta' => ['pagination' => [
                'total' => $page->total(), 'page' => $page->currentPage(),
                'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
            ]],
        ]);
    }

    public function store(UploadLibraryMediaRequest $request): JsonResponse
    {
        try {
            $asset = $this->service->uploadToLibrary(
                $request->validated('file'),
                MediaType::from($request->validated('type')),
                $request->validated('alt_text'),
            );
            return response()->json(['data' => new MediaAssetResource($asset)], 201);
        } catch (MediaUploadException) {
            return response()->json(['error' => [
                'code' => 'MEDIA_UPLOAD_FAILED',
                'message' => 'Dịch vụ lưu trữ media tạm thời không khả dụng. Vui lòng thử lại sau.',
            ]], 503);
        }
    }

    public function update(Request $request, MediaAsset $asset): JsonResponse
    {
        $data = $request->validate(['alt_text' => ['present', 'nullable', 'string', 'max:255']]);
        $asset->update(['alt_text' => $data['alt_text']]);
        return response()->json(['data' => new MediaAssetResource($asset->fresh())]);
    }

    public function destroy(MediaAsset $asset): JsonResponse
    {
        try {
            $this->service->deleteAsset($asset);
            return response()->json(null, 204);
        } catch (MediaInUseException $e) {
            return response()->json(['error' => [
                'code' => 'MEDIA_IN_USE',
                'message' => "Ảnh đang được dùng bởi {$e->usageCount} nơi. Hãy gỡ khỏi các nơi đó trước khi xoá.",
                'details' => ['usage_count' => $e->usageCount],
            ]], 409);
        }
    }
}
