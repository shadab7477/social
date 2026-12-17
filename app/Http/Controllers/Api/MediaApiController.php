<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\MediaFolder;
use App\Services\Media\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $folderId = $request->query('folder_id');
        $type = (string) $request->query('type', 'all');
        $search = trim((string) $request->query('search', ''));

        $folders = MediaFolder::when(
            $folderId !== null && $folderId !== '',
            fn ($q) => $q->where('parent_id', (int) $folderId),
            fn ($q) => $q->whereNull('parent_id')
        )->withCount('assets')->orderBy('name')->get()->map(fn (MediaFolder $f) => [
            'id' => $f->id,
            'name' => $f->name,
            'assets_count' => (int) $f->assets_count,
        ])->values();

        $assetsQuery = MediaAsset::with('tags');
        if ($folderId !== null && $folderId !== '') {
            $assetsQuery->where('folder_id', (int) $folderId);
        } else {
            $assetsQuery->whereNull('folder_id');
        }

        if ($type !== '' && $type !== 'all') {
            $assetsQuery->where('media_type', $type);
        }

        if ($search !== '') {
            $assetsQuery->where('file_name', 'like', "%{$search}%");
        }

        $assets = $assetsQuery->latest()->paginate(30);

        return response()->json([
            'folders' => $folders,
            'assets' => $assets->getCollection()->map(fn (MediaAsset $a) => [
                'id' => $a->id,
                'folder_id' => $a->folder_id,
                'file_name' => $a->file_name,
                'media_type' => $a->media_type,
                'mime_type' => $a->mime_type,
                'file_size' => (int) $a->file_size,
                'human_size' => $a->humanFileSize(),
                'width' => $a->width,
                'height' => $a->height,
                'aspect_ratio' => $a->aspect_ratio,
                'public_url' => $a->public_url,
                'thumbnail_url' => $a->thumbnail_url,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function upload(Request $request, MediaStorageService $storageService): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
            'folder_id' => ['nullable', 'integer'],
        ]);

        $workspace = app('current_workspace');
        $folderId = $request->input('folder_id') ? (int) $request->input('folder_id') : null;
        if ($folderId !== null) {
            MediaFolder::findOrFail($folderId);
        }

        $asset = $storageService->storeUploadedFile(
            $request->file('file'),
            $workspace,
            $request->user(),
            $folderId
        );

        return response()->json([
            'message' => 'Media uploaded successfully.',
            'asset' => [
                'id' => $asset->id,
                'folder_id' => $asset->folder_id,
                'file_name' => $asset->file_name,
                'media_type' => $asset->media_type,
                'mime_type' => $asset->mime_type,
                'file_size' => (int) $asset->file_size,
                'human_size' => $asset->humanFileSize(),
                'width' => $asset->width,
                'height' => $asset->height,
                'aspect_ratio' => $asset->aspect_ratio,
                'public_url' => $asset->public_url,
                'thumbnail_url' => $asset->thumbnail_url,
                'created_at' => $asset->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function createFolder(Request $request, MediaStorageService $storageService): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $workspace = app('current_workspace');
        $folder = $storageService->createFolder(
            $workspace,
            $validated['name'],
            $validated['parent_id'] ?? null
        );

        return response()->json([
            'message' => 'Folder created.',
            'folder' => [
                'id' => $folder->id,
                'name' => $folder->name,
                'assets_count' => 0,
            ],
        ], 201);
    }

    public function destroy(int $assetId, MediaStorageService $storageService): JsonResponse
    {
        $asset = MediaAsset::findOrFail($assetId);
        $storageService->deleteMediaAsset($asset);

        return response()->json(['message' => 'Media asset deleted.']);
    }
}

