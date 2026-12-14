{{-- A titled list "label: count". Expects $title, $rows (label => count), $emptyText; optional $dates = true formats labels as dates. --}}
<div class="rounded-lg border border-gray-200 bg-white shadow-sm">
    <div class="border-b border-gray-100 px-4 py-3">
        <h3 class="font-medium text-gray-900">{{ $title }}</h3>
    </div>

    @if($rows->isEmpty())
        <div class="p-4 text-sm text-gray-500">{{ $emptyText }}</div>
    @else
        <ul class="flex max-h-96 flex-col divide-y divide-gray-100 overflow-y-auto">
            @foreach($rows as $label => $count)
                <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                    <span class="min-w-0 break-words text-gray-900">{{ ($dates ?? false) ? \Illuminate\Support\Carbon::parse($label)->format('d.m.Y') : $label }}</span>
                    <span class="shrink-0 font-medium text-gray-700">{{ $count }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
