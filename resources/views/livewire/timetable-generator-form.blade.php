<div class="flex flex-col gap-8">
    <form wire:submit="generate" class="flex max-w-2xl flex-col gap-5" aria-label="{{ __('Generate timetables') }}">
        <p class="text-sm text-muted-foreground">
            {{ __('Drafts are created for :period. Nothing is published until you review it.', ['period' => $period?->name ?? __('the working academic period')]) }}
            {{ __('Set up first:') }}
            <a class="underline" href="{{ route('timetable-blocks.index') }}">{{ __('school day') }}</a>,
            <a class="underline" href="{{ route('timetable-teacher-rules.index') }}">{{ __('teacher rules') }}</a>,
            <a class="underline" href="{{ route('timetable-offering-rules.index') }}">{{ __('offering rules') }}</a>.
        </p>

        <fieldset class="flex flex-col gap-3">
            <legend class="text-sm font-medium">{{ __('Who teaches each subject') }}</legend>
            @foreach ($modes as $mode)
                <label class="flex items-start gap-3 rounded-md border border-input p-3 text-sm">
                    <input type="radio" wire:model="teacherMode" value="{{ $mode->value }}" class="mt-1">
                    <span>
                        <span class="font-medium">{{ $mode->label() }}</span>
                        <span class="block text-muted-foreground">{{ $mode->description() }}</span>
                    </span>
                </label>
            @endforeach
        </fieldset>

        <div>
            <label for="timeLimit" class="text-sm text-muted-foreground">{{ __('Seconds the solver may search') }}</label>
            <input id="timeLimit" type="number" wire:model="timeLimit" min="1" max="{{ config('timetable.max_time_limit_seconds') }}" class="mt-1 h-11 w-40 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('timeLimit') }}>
            <x-field-error name="timeLimit" class="mt-1" />
        </div>

        @error('generate')
            <p role="alert" class="text-sm text-destructive">{{ $message }}</p>
        @enderror

        <div>
            <april:button type="submit" class="h-11 select-none" wire:loading.attr="disabled" wire:target="generate">{{ __('Generate drafts') }}</april:button>
            <span wire:loading wire:target="generate" class="ml-3 text-sm text-muted-foreground">{{ __('Searching for a schedule…') }}</span>
        </div>
    </form>

    <section aria-label="{{ __('Recent attempts') }}" class="flex flex-col gap-4">
        <h2 class="text-lg font-semibold">{{ __('Recent attempts') }}</h2>

        @forelse ($runs as $run)
            <div wire:key="run-{{ $run->id }}" class="rounded-md border border-input p-4 text-sm">
                <p class="font-medium">
                    {{ $run->status->label() }}
                    <span class="font-normal text-muted-foreground">· {{ $run->created_at->diffForHumans() }}@if ($run->requester) · {{ $run->requester->name }}@endif · {{ $run->teacher_mode->label() }}</span>
                </p>

                @foreach ($run->timetables() as $timetable)
                    <p wire:key="run-{{ $run->id }}-timetable-{{ $timetable->id }}">
                        <a class="underline" href="{{ route('timetables.show', $timetable) }}">{{ $timetable->name }}</a>
                    </p>
                @endforeach

                @if (!empty($run->diagnostics))
                    <ul class="mt-2 list-disc pl-5 text-muted-foreground">
                        @foreach ($run->diagnostics as $note)
                            <li>{{ $note }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <p class="text-sm text-muted-foreground">{{ __('No attempts yet.') }}</p>
        @endforelse
    </section>
</div>
