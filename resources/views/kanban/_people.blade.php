{{-- Caixas de pessoas da empresa. $selected: lista de UUIDs. --}}
<div class="mt-1.5 grid grid-cols-1 gap-x-5 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($people as $person)
        <label class="inline-flex min-h-touch min-w-0 items-center gap-2 text-sm lg:min-h-[2.5rem]">
            <input type="checkbox" name="{{ $name }}" value="{{ $person->uuid }}" class="checkbox" @checked(in_array($person->uuid, $selected, true)) @disabled($disabled)>
            <span class="min-w-0 break-words">{{ $person->name }}</span>
        </label>
    @endforeach
</div>
