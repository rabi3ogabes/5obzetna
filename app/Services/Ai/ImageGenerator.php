<?php

namespace App\Services\Ai;

interface ImageGenerator
{
    /** e.g. "nano_banana" */
    public function provider(): string;

    public function model(): string;

    /**
     * @param  string  $aspect  "2:3" (poster) or "16:9" (backdrop)
     * @return string the raw image bytes (PNG, JPEG or WebP)
     */
    public function generate(string $prompt, string $aspect): string;
}
