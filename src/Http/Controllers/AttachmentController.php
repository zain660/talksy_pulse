<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use TalksyPulse\Chat\Models\Attachment;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|max:' . config('messenger.uploads.max_file_size', 10240),
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        $allowed = config('messenger.uploads.allowed_extensions', []);
        if (!in_array($extension, $allowed)) {
            return response()->json(['error' => 'File type not allowed'], 422);
        }

        $disk = config('messenger.uploads.disk', 'public');
        $directory = config('messenger.uploads.directory', 'messenger');
        $path = $file->store($directory . '/' . date('Y/m'), $disk);

        // Generate thumbnail for images
        $thumbnailPath = null;
        if (in_array($extension, config('messenger.uploads.image_extensions', []))) {
            $thumbnailPath = $path; // Same path for now, you can add image manipulation here
        }

        $attachment = Attachment::create([
            'message_id' => 0, // Will be updated when message is sent
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_type' => $extension,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'thumbnail_path' => $thumbnailPath,
        ]);

        return response()->json([
            'attachment' => [
                'id' => $attachment->id,
                'file_name' => $attachment->file_name,
                'url' => $attachment->url,
                'file_type' => $attachment->file_type,
                'file_size' => $attachment->file_size,
                'human_size' => $attachment->getHumanSize(),
                'is_image' => $attachment->isImage(),
                'is_video' => $attachment->isVideo(),
                'is_audio' => $attachment->isAudio(),
            ],
        ], 201);
    }
}
