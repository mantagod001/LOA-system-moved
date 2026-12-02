@props([
    'label' => 'Reason for leave',
    'value' => '',
    'url',
    'purpose' => 'leave',
])

@php
    $examples = match ($purpose) {
        'update' => [
            [
                'label' => 'Medical recovery',
                'text' => 'I have fully recovered and been medically cleared to resume my studies earlier than my original expected return date.',
            ],
            [
                'label' => 'Family matter resolved',
                'text' => 'The family matter that required my leave has been resolved ahead of schedule, and I am now ready to return to my classes.',
            ],
            [
                'label' => 'Financial / Work ready',
                'text' => 'My work and financial obligations have stabilized earlier than expected, allowing me to resume my studies on the revised return date.',
            ],
        ],
        'extension' => [
            [
                'label' => 'Continued medical care',
                'text' => 'I respectfully request an extension of my approved leave of absence to complete ongoing medical treatment and recovery before resuming classes.',
            ],
            [
                'label' => 'Ongoing family support',
                'text' => 'Due to continuing family responsibilities that still require my presence, I need to extend my leave of absence until the new return date.',
            ],
            [
                'label' => 'Continued work / financial',
                'text' => 'I need additional time away from my studies to complete my work obligations and secure the resources needed before returning.',
            ],
        ],
        default => [
            [
                'label' => 'Medical',
                'text' => 'I need to take a leave of absence for medical treatment and recovery. I will return when I am cleared to continue my studies.',
            ],
            [
                'label' => 'Family',
                'text' => 'I need to take a leave of absence to assist my family with an urgent personal matter. I will return as soon as I can continue my studies.',
            ],
            [
                'label' => 'Work',
                'text' => 'I need to take a leave of absence to work and support my education. I will return in the school year and semester listed on this form.',
            ],
        ],
    };
@endphp

<div data-grammar-check data-grammar-url="{{ $url }}" data-reason-purpose="{{ $purpose }}">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <label for="reason" class="block text-sm font-medium text-maroon-900">{{ $label }}</label>
        <button type="button" data-paraphrase-run
            class="inline-flex items-center gap-1.5 rounded-lg border border-maroon-900/20 bg-cream-100 px-3 py-1.5 text-xs font-semibold text-maroon-900 shadow-sm hover:bg-cream-200 disabled:cursor-not-allowed disabled:opacity-60">
            <span data-btn-label>✨ Polish & make formal</span>
        </button>
    </div>
    <button type="button" data-reason-examples-toggle
        class="mt-1 text-xs font-semibold text-maroon-800 underline decoration-maroon-800/30 underline-offset-2 hover:text-maroon-950">
        Need an example?
    </button>
    <div class="mt-2 hidden space-y-2 rounded-xl border border-maroon-900/10 bg-cream-50 px-3 py-3" data-reason-examples>
        <p class="text-xs text-maroon-800/70">Tap one to start. You can edit it after.</p>
        @foreach ($examples as $example)
            <button type="button" data-reason-example
                class="block w-full rounded-lg border border-maroon-900/10 bg-white px-3 py-2 text-left text-sm text-maroon-900 hover:bg-maroon-50"
                data-reason-text="{{ $example['text'] }}">{{ $example['label'] }}</button>
        @endforeach
    </div>
    <textarea id="reason" name="reason" rows="5" required data-grammar-source
        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2">{{ $value }}</textarea>
    @error('reason') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror

    <p class="mt-2 hidden text-sm" data-grammar-status></p>

    <div class="mt-3 hidden space-y-3 rounded-xl border border-maroon-900/10 bg-white p-4" data-grammar-preview>
        <p class="text-xs font-semibold uppercase tracking-wider text-maroon-600">Suggested wording</p>
        <p class="whitespace-pre-wrap text-sm text-maroon-900" data-grammar-suggested></p>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-grammar-accept
                class="rounded-lg bg-maroon-800 px-3 py-1.5 text-xs font-semibold text-cream-50 hover:bg-maroon-700">
                Use this version
            </button>
            <button type="button" data-grammar-keep
                class="rounded-lg border border-maroon-900/20 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-800 hover:bg-maroon-50">
                Keep mine
            </button>
        </div>
    </div>
</div>
