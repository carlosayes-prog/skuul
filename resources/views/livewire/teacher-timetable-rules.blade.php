<div class="flex flex-col gap-8">
    <div class="max-w-md">
        <label for="teacherId" class="text-sm text-muted-foreground">Teacher</label>
        <select id="teacherId" wire:model.live="teacherId" class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm">
            <option value="">Choose a teacher</option>
            @foreach ($teachers as $item)
                <option value="{{ $item->id }}">{{ $item->name }}</option>
            @endforeach
        </select>
    </div>

    @if ($teacher)
        <section aria-label="Subjects {{ $teacher->name }} can teach" class="flex max-w-2xl flex-col gap-3">
            <h2 class="text-lg font-semibold">Can teach</h2>
            <form wire:submit="addEligibility" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="subjectId" class="text-sm text-muted-foreground">Subject</label>
                    <select id="subjectId" wire:model="subjectId" class="mt-1 h-11 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('subjectId') }}>
                        <option value="">Choose</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="levelId" class="text-sm text-muted-foreground">Level</label>
                    <select id="levelId" wire:model="levelId" class="mt-1 h-11 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('levelId') }}>
                        <option value="">Every level</option>
                        @foreach ($levels as $level)
                            <option value="{{ $level->id }}">{{ $level->name }}</option>
                        @endforeach
                    </select>
                </div>
                <april:button type="submit" class="h-11 select-none">Add</april:button>
            </form>
            <x-field-error name="subjectId" />
            <x-field-error name="levelId" />
            <ul class="text-sm">
                @foreach ($eligibilities as $row)
                    <li wire:key="eligibility-{{ $row->id }}" class="flex justify-between border-t border-input py-2">
                        <span>{{ $subjects->firstWhere('id', $row->subject_id)?->name }} · {{ $levels->firstWhere('id', $row->academic_level_id)?->name ?? 'Every level' }}</span>
                        <button type="button" wire:click="removeEligibility({{ $row->id }})" wire:confirm="Stop clearing {{ $teacher->name }} for this subject?" class="text-destructive underline" aria-label="Remove {{ $subjects->firstWhere('id', $row->subject_id)?->name }}">Remove</button>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-label="When {{ $teacher->name }} cannot teach" class="flex max-w-2xl flex-col gap-3">
            <h2 class="text-lg font-semibold">Cannot teach</h2>
            <form wire:submit="addUnavailability" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="weekdayId" class="text-sm text-muted-foreground">Day</label>
                    <select id="weekdayId" wire:model="weekdayId" class="mt-1 h-11 rounded-md border border-input bg-background px-3 text-sm">
                        @foreach ($days as $day)
                            <option value="{{ $day }}">{{ \Illuminate\Support\Carbon::create(2024, 1, $day)->format('l') }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="blockId" class="text-sm text-muted-foreground">Block</label>
                    <select id="blockId" wire:model="blockId" class="mt-1 h-11 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('blockId') }}>
                        <option value="">Whole day</option>
                        @foreach ($blocks as $block)
                            <option value="{{ $block->id }}">{{ $block->name }} ({{ $block->start_time }})</option>
                        @endforeach
                    </select>
                </div>
                <april:button type="submit" class="h-11 select-none">Add</april:button>
            </form>
            <x-field-error name="blockId" />
            <ul class="text-sm">
                @foreach ($unavailabilities as $row)
                    <li wire:key="unavailability-{{ $row->id }}" class="flex justify-between border-t border-input py-2">
                        <span>{{ \Illuminate\Support\Carbon::create(2024, 1, $row->weekday_id)->format('l') }} · {{ $row->block?->name ?? 'Whole day' }}</span>
                        <button type="button" wire:click="removeUnavailability({{ $row->id }})" wire:confirm="Allow {{ $teacher->name }} to teach then again?" class="text-destructive underline" aria-label="Remove {{ \Illuminate\Support\Carbon::create(2024, 1, $row->weekday_id)->format('l') }} {{ $row->block?->name ?? 'whole day' }}">Remove</button>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-label="Workload of {{ $teacher->name }}" class="flex max-w-2xl flex-col gap-3">
            <h2 class="text-lg font-semibold">Workload</h2>
            <form wire:submit="saveLimits" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="maxPerDay" class="text-sm text-muted-foreground">Periods per day</label>
                    <input id="maxPerDay" type="number" min="1" max="20" wire:model="maxPerDay" class="mt-1 h-11 w-32 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('maxPerDay') }}>
                </div>
                <div>
                    <label for="maxPerWeek" class="text-sm text-muted-foreground">Periods per week</label>
                    <input id="maxPerWeek" type="number" min="1" max="100" wire:model="maxPerWeek" class="mt-1 h-11 w-32 rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('maxPerWeek') }}>
                </div>
                <april:button type="submit" class="h-11 select-none">Save limits</april:button>
            </form>
            <p class="text-xs text-muted-foreground">Leave a field empty for no limit.</p>
            <x-field-error name="maxPerDay" />
            <x-field-error name="maxPerWeek" />
        </section>
    @endif
</div>
