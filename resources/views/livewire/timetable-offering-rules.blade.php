<div class="flex flex-col gap-4">
    <p class="max-w-2xl text-sm text-muted-foreground">{{ __('Only active offerings with periods a week are scheduled. Doubles are pairs of back-to-back periods and count inside the weekly total.') }}</p>

    <table class="w-full text-sm">
        <caption class="sr-only">{{ __('Timetable rules of each offering') }}</caption>
        <thead>
            <tr class="text-left text-muted-foreground">
                <th scope="col" class="py-2">{{ __('Offering') }}</th>
                <th scope="col">{{ __('Periods a week') }}</th>
                <th scope="col">{{ __('Most a day') }}</th>
                <th scope="col">{{ __('Doubles') }}</th>
                <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($offerings as $offering)
                <tr wire:key="offering-{{ $offering->id }}" class="border-t border-input">
                    <td class="py-2">{{ $offering->qualifiedName() }}</td>
                    <td><input type="number" min="1" max="80" wire:model="rules.{{ $offering->id }}.weekly" aria-label="{{ __('Periods a week for :name', ['name' => $offering->qualifiedName()]) }}" class="h-10 w-24 rounded-md border border-input bg-background px-2" {{ field_error_bindings('rules.'.$offering->id.'.weekly') }}></td>
                    <td><input type="number" min="1" max="20" wire:model="rules.{{ $offering->id }}.daily" aria-label="{{ __('Most periods a day for :name', ['name' => $offering->qualifiedName()]) }}" class="h-10 w-24 rounded-md border border-input bg-background px-2" {{ field_error_bindings('rules.'.$offering->id.'.daily') }}></td>
                    <td><input type="number" min="0" max="40" wire:model="rules.{{ $offering->id }}.doubles" aria-label="{{ __('Doubles for :name', ['name' => $offering->qualifiedName()]) }}" class="h-10 w-24 rounded-md border border-input bg-background px-2" {{ field_error_bindings('rules.'.$offering->id.'.doubles') }}></td>
                    <td class="text-right"><button type="button" wire:click="save({{ $offering->id }})" class="underline" aria-label="{{ __('Save :name', ['name' => $offering->qualifiedName()]) }}">{{ __('Save') }}</button></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-4 text-muted-foreground">{{ __('No offerings in this period.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    @foreach ($errors->keys() as $key)
        <p role="alert" class="text-sm text-destructive">{{ $errors->first($key) }}</p>
    @endforeach
</div>
