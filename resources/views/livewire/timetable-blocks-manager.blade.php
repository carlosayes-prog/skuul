<div class="flex flex-col gap-8">
    <form wire:submit="add" class="grid max-w-3xl grid-cols-1 gap-4 sm:grid-cols-2" aria-label="{{ __('Add a block') }}">
        <div>
            <label for="name" class="text-sm text-muted-foreground">{{ __('Name') }}</label>
            <input id="name" wire:model="name" required maxlength="100" placeholder="{{ __('Period 1') }}" class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('name') }}>
            <x-field-error name="name" class="mt-1" />
        </div>
        <div>
            <label for="kind" class="text-sm text-muted-foreground">{{ __('Kind') }}</label>
            <select id="kind" wire:model="kind" class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm">
                @foreach ($kinds as $item)
                    <option value="{{ $item->value }}">{{ $item->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="startTime" class="text-sm text-muted-foreground">{{ __('Starts') }}</label>
            <input id="startTime" type="time" wire:model="startTime" required class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('startTime') }}>
            <x-field-error name="startTime" class="mt-1" />
        </div>
        <div>
            <label for="stopTime" class="text-sm text-muted-foreground">{{ __('Ends') }}</label>
            <input id="stopTime" type="time" wire:model="stopTime" required class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('stopTime') }}>
            <x-field-error name="stopTime" class="mt-1" />
        </div>
        <div class="sm:col-span-2">
            <label for="academicLevelId" class="text-sm text-muted-foreground">{{ __('Level') }}</label>
            <select id="academicLevelId" wire:model="academicLevelId" class="mt-1 h-11 w-full rounded-md border border-input bg-background px-3 text-sm" {{ field_error_bindings('academicLevelId') }}>
                <option value="">{{ __('Every level') }}</option>
                @foreach ($levels as $level)
                    <option value="{{ $level->id }}">{{ $level->name }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-muted-foreground">{{ __('Breaks apply to every level. Blocks cannot overlap, even across levels.') }}</p>
            <x-field-error name="academicLevelId" class="mt-1" />
        </div>
        <div class="sm:col-span-2 flex justify-end">
            <april:button type="submit" class="h-11 select-none" wire:loading.attr="disabled" wire:target="add">{{ __('Add the block') }}</april:button>
        </div>
    </form>

    <table class="w-full max-w-3xl text-sm">
        <caption class="sr-only">{{ __('Blocks of the school day') }}</caption>
        <thead>
            <tr class="text-left text-muted-foreground">
                <th scope="col" class="py-2">{{ __('Time') }}</th>
                <th scope="col">{{ __('Name') }}</th>
                <th scope="col">{{ __('Kind') }}</th>
                <th scope="col">{{ __('Level') }}</th>
                <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($blocks as $block)
                <tr wire:key="block-{{ $block->id }}" class="border-t border-input">
                    <td class="py-2">{{ $block->start_time }}–{{ $block->stop_time }}</td>
                    <td>{{ $block->name }}</td>
                    <td>{{ $block->kind->label() }}</td>
                    <td>{{ $block->academicLevel?->name ?? 'Every level' }}</td>
                    <td class="text-right">
                        <button type="button" wire:click="remove({{ $block->id }})" wire:confirm="{{ __('Remove :name from the school day?', ['name' => $block->name]) }}" class="text-destructive underline" aria-label="{{ __('Remove :name', ['name' => $block->name]) }}">{{ __('Remove') }}</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-4 text-muted-foreground">{{ __('No blocks yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
