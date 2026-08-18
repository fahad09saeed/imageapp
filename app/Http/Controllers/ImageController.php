<?php

namespace App\Http\Controllers;

use App\Models\Image as ImageModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

class ImageController extends Controller
{
    public function index(Request $request)
{
    $images = $request->user()
        ->images()
        ->latest()
        ->get()
        ->map(function ($image) {
            return [
                'id' => $image->id,
                'original_name' => $image->original_name,
                'width' => $image->width,
                'height' => $image->height,

                'original_url' => Storage::disk('public')
                    ->url($image->original_path),

                'processed_url' => Storage::disk('public')
                    ->url($image->processed_path),

                'created_at' => $image->created_at,
            ];
        });

    return response()->json([
        'images' => $images,
    ]);
}

    public function store(Request $request)
    {
        $request->validate([
            'image' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
        ]);

        $user = $request->user();

        $upload = $request->file('image');

        /*
        |--------------------------------------------------------------------------
        | Store original image
        |--------------------------------------------------------------------------
        */

        $originalExtension = $upload->getClientOriginalExtension();

        $originalFilename = Str::uuid() . '.' . $originalExtension;

        $originalPath = $upload->storeAs(
            'images/original',
            $originalFilename,
            'public'
        );

        /*
        |--------------------------------------------------------------------------
        | Process image
        |--------------------------------------------------------------------------
        */

        $image = Image::read($upload);

        $width = $image->width();
        $height = $image->height();

        // Resize while maintaining aspect ratio.
        $image->scaleDown(width: 1200);

        // Convert processed image to WebP.
        $encoded = $image->toWebp(quality: 80);

        /*
        |--------------------------------------------------------------------------
        | Store processed image
        |--------------------------------------------------------------------------
        */

        $processedFilename = Str::uuid() . '.webp';

        $processedPath = 'images/processed/' . $processedFilename;

        Storage::disk('public')->put(
            $processedPath,
            $encoded
        );

        /*
        |--------------------------------------------------------------------------
        | Save database record
        |--------------------------------------------------------------------------
        */

        $imageRecord = $user->images()->create([
            'original_name' => $upload->getClientOriginalName(),
            'original_path' => $originalPath,
            'processed_path' => $processedPath,
            'mime_type' => $upload->getMimeType(),
            'width' => $width,
            'height' => $height,
        ]);

        return response()->json([
            'message' => 'Image uploaded and processed successfully',
            'image' => $imageRecord,
            'original_url' => Storage::disk('public')->url($originalPath),
            'processed_url' => Storage::disk('public')->url($processedPath),
        ], 201);
    }

    public function show(Request $request, ImageModel $image)
    {
        // Make sure the image belongs to logged-in user.
        abort_unless(
            $image->user_id === $request->user()->id,
            403
        );

        return response()->json([
            'image' => $image,
            'original_url' => Storage::disk('public')->url(
                $image->original_path
            ),
            'processed_url' => Storage::disk('public')->url(
                $image->processed_path
            ),
        ]);
    }

    public function destroy(Request $request, ImageModel $image)
    {
        abort_unless(
            $image->user_id === $request->user()->id,
            403
        );

        Storage::disk('public')->delete([
            $image->original_path,
            $image->processed_path,
        ]);

        $image->delete();

        return response()->json([
            'message' => 'Image deleted successfully',
        ]);
    }
}