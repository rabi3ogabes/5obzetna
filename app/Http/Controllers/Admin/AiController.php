<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiGeneration;
use App\Models\Setting;
use App\Services\Ai\AiException;
use App\Services\Ai\ClaudeWriter;
use App\Services\Ai\HiggsfieldImage;
use App\Services\Ai\ImageDrafts;
use App\Services\Ai\ImageGenerator;
use App\Services\Ai\NanoBananaImage;
use App\Support\AiSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiController extends Controller
{
    /** Form fields sent as context for each target, as the forms name them. */
    private const CONTEXT = [
        'movie' => ['title', 'original_title', 'type', 'year', 'duration', 'quality', 'language', 'country', 'director', 'cast', 'categories', 'excerpt', 'description', 'notes'],
        'page' => ['title', 'content', 'notes'],
        'category' => ['name', 'description', 'notes'],
    ];

    public function edit(): View
    {
        $secrets = [];
        foreach (AiSettings::secretNames() as $name) {
            $secrets[$name] = ['hint' => AiSettings::hint($name), 'source' => AiSettings::secretSource($name)];
        }

        $since = now()->subDays(30);

        return view('admin.ai.settings', [
            'ai' => AiSettings::all(),
            'secrets' => $secrets,
            'recent' => AiGeneration::query()->with('user:id,name')->latest('id')->limit(15)->get(),
            'usage' => [
                'requests' => AiGeneration::query()->where('created_at', '>=', $since)->count(),
                'failed' => AiGeneration::query()->where('created_at', '>=', $since)->where('success', false)->count(),
                'images' => AiGeneration::query()->where('created_at', '>=', $since)->where('success', true)->where('provider', '!=', 'claude')->count(),
                'input_tokens' => (int) AiGeneration::query()->where('created_at', '>=', $since)->sum('input_tokens'),
                'output_tokens' => (int) AiGeneration::query()->where('created_at', '>=', $since)->sum('output_tokens'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $key = ['nullable', 'string', 'max:400', 'regex:/^\S+$/'];
        $data = $request->validate([
            'ai_claude_model' => ['required', Rule::in(array_keys(AiSettings::CLAUDE_MODELS))],
            'ai_claude_effort' => ['required', Rule::in(array_keys(AiSettings::EFFORTS))],
            'ai_writing_instructions' => ['nullable', 'string', 'max:2000'],
            'ai_image_provider' => ['required', Rule::in(array_keys(AiSettings::IMAGE_PROVIDERS))],
            'ai_nano_banana_model' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9.\-]*$/'],
            'ai_higgsfield_model' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9][a-z0-9._\-]*(\/[a-z0-9][a-z0-9._\-]*)*$/i'],
            'ai_higgsfield_arguments' => ['nullable', 'string', 'max:2000', function ($attr, $value, $fail) {
                if ($value !== null && trim($value) !== '' && ! is_array(json_decode($value, true))) {
                    $fail('Extra arguments must be a JSON object, e.g. {"resolution": "2K"}.');
                }
            }],
            'ai_image_style' => ['nullable', 'string', 'max:1000'],
            'claude_key' => $key, 'gemini_key' => $key, 'higgsfield_key' => $key, 'higgsfield_secret' => $key,
        ], ['regex' => 'The :attribute format is invalid (no spaces allowed).']);

        Setting::put([
            'ai_text_enabled' => $request->boolean('ai_text_enabled') ? '1' : '0',
            'ai_image_enabled' => $request->boolean('ai_image_enabled') ? '1' : '0',
            'ai_claude_model' => $data['ai_claude_model'],
            'ai_claude_effort' => $data['ai_claude_effort'],
            'ai_writing_instructions' => trim($data['ai_writing_instructions'] ?? ''),
            'ai_image_provider' => $data['ai_image_provider'],
            'ai_nano_banana_model' => $data['ai_nano_banana_model'],
            'ai_higgsfield_model' => trim($data['ai_higgsfield_model'], '/'),
            'ai_higgsfield_arguments' => trim($data['ai_higgsfield_arguments'] ?? '') ?: '{}',
            'ai_image_style' => trim($data['ai_image_style'] ?? ''),
        ]);

        // A blank key field keeps the saved key; "remove" deletes it.
        foreach (AiSettings::secretNames() as $name) {
            if ($request->boolean('remove_'.$name)) {
                AiSettings::putSecret($name, null);
            } elseif (filled($data[$name] ?? null)) {
                AiSettings::putSecret($name, trim($data[$name]));
            }
        }

        return redirect()->route('admin.ai.edit')->with('success', 'AI settings saved.');
    }

    public function test(string $provider, ClaudeWriter $claude, NanoBananaImage $nano): RedirectResponse
    {
        try {
            $name = $provider === 'claude' ? $claude->test() : $nano->test();

            return back()->with('success', 'Connection works: '.$name.' is ready.');
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /** Write text for a movie, page or category form. Returns field => value; nothing is saved. */
    public function text(Request $request, ClaudeWriter $claude): JsonResponse
    {
        if (! AiSettings::enabled('ai_text_enabled')) {
            return response()->json(['message' => 'AI text generation is turned off in AI settings.'], 422);
        }

        $data = $request->validate([
            'target' => ['required', Rule::in(array_keys(self::CONTEXT))],
            'context' => ['array'],
            'context.*' => ['nullable', 'string', 'max:20000'],
        ]);
        $context = array_intersect_key($data['context'] ?? [], array_flip(self::CONTEXT[$data['target']]));
        $subject = $context['title'] ?? $context['name'] ?? '';
        if (trim($subject) === '' && trim($context['notes'] ?? '') === '') {
            return response()->json(['message' => 'Type a title first (and optional notes), then ask Claude to write.'], 422);
        }

        @set_time_limit(240);
        $started = microtime(true);
        try {
            $fields = $claude->write($data['target'], $context);
            $this->log($request, 'claude', $claude->model(), $data['target'], $subject, $started, null, $claude->usage);

            return response()->json(['fields' => $fields]);
        } catch (AiException $e) {
            $this->log($request, 'claude', $claude->model(), $data['target'], $subject, $started, $e->getMessage());

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Generate a poster or backdrop and return the draft path the form sends back on save. */
    public function image(Request $request): JsonResponse
    {
        if (! AiSettings::enabled('ai_image_enabled')) {
            return response()->json(['message' => 'AI image generation is turned off in AI settings.'], 422);
        }

        $data = $request->validate([
            'kind' => ['required', Rule::in(['poster', 'backdrop'])],
            'provider' => ['nullable', Rule::in(array_keys(AiSettings::IMAGE_PROVIDERS))],
            'prompt' => ['nullable', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:250'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
        ]);
        $prompt = $this->imagePrompt($data);
        if ($prompt === null) {
            return response()->json(['message' => 'Describe the image, or type a title first.'], 422);
        }

        $generator = $this->imageGenerator($data['provider'] ?? AiSettings::get('ai_image_provider'));
        @set_time_limit(240);
        $started = microtime(true);
        try {
            $path = ImageDrafts::store($generator->generate($prompt, $data['kind'] === 'poster' ? '2:3' : '16:9'));
            $this->log($request, $generator->provider(), $generator->model(), $data['kind'], $data['title'] ?? $prompt, $started);

            return response()->json(['path' => $path, 'url' => Storage::disk('public')->url($path)]);
        } catch (AiException $e) {
            $this->log($request, $generator->provider(), $generator->model(), $data['kind'], $data['title'] ?? $prompt, $started, $e->getMessage());

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function imageGenerator(string $provider): ImageGenerator
    {
        return app($provider === 'higgsfield' ? HiggsfieldImage::class : NanoBananaImage::class);
    }

    private function imagePrompt(array $data): ?string
    {
        $subject = trim($data['prompt'] ?? '');
        if ($subject === '') {
            if (trim($data['title'] ?? '') === '') {
                return null;
            }
            $subject = 'Artwork for the title "'.trim($data['title']).'". '.Str::limit(trim(strip_tags($data['excerpt'] ?? '')), 600);
        }

        $format = $data['kind'] === 'poster'
            ? 'Vertical 2:3 movie poster artwork.'
            : 'Wide 16:9 cinematic background image with calm negative space so overlaid text stays readable.';

        return trim($format.' '.$subject.' '.AiSettings::get('ai_image_style'));
    }

    private function log(Request $request, string $provider, string $model, string $target, string $subject, float $started, ?string $error = null, array $usage = []): void
    {
        AiGeneration::create([
            'user_id' => $request->user()?->id,
            'provider' => $provider,
            'model' => Str::limit($model, 120, ''),
            'target' => $target,
            'subject' => Str::limit($subject, 240),
            'success' => $error === null,
            'error' => $error ? Str::limit($error, 490) : null,
            'input_tokens' => $usage['input_tokens'] ?? null,
            'output_tokens' => $usage['output_tokens'] ?? null,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
