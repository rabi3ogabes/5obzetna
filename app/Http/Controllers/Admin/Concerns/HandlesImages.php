<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Services\Ai\ImageDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait HandlesImages
{
    /** Validation rule for uploaded images (no SVG: it can carry scripts). */
    protected function imageRule(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'];
    }

    /** Store an uploaded (or AI-generated) image with a random name and return its path, or keep the old one. */
    protected function storeImage(Request $request, string $field, string $folder, ?string $current = null): ?string
    {
        if ($request->boolean('remove_'.$field)) {
            $this->deleteImage($current);
            $current = null;
        }

        if (! $request->hasFile($field)) {
            // An AI-generated image chosen in the form (only drafts made in this session are accepted).
            $draft = $request->input('ai_'.$field);
            if (ImageDrafts::owns($draft)) {
                $path = ImageDrafts::claim($draft, $folder);
                $this->deleteImage($current);

                return $path;
            }

            return $current;
        }

        $file = $request->file($field);
        $path = $file->storeAs($folder.'/'.now()->format('Y/m'), Str::random(32).'.'.$file->extension(), 'public');
        $this->deleteImage($current);

        return $path;
    }

    protected function deleteImage(?string $path): void
    {
        if ($path && ! Str::startsWith($path, ['http://', 'https://'])) {
            Storage::disk('public')->delete($path);
        }
    }
}
