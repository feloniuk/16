@extends('layouts.app')

@section('title', 'Звіти')

@section('content')
@php
    $reports = [
        ['route' => 'reports.repairs', 'icon' => 'bi-tools', 'title' => 'Заявки на ремонт', 'text' => 'Кількість заявок за період: за статусами, філіями та днями.'],
        ['route' => 'reports.cartridges', 'icon' => 'bi-printer', 'title' => 'Заміна картриджів', 'text' => 'Заміни за період: за типами картриджів, філіями та днями.'],
        ['route' => 'reports.inventory', 'icon' => 'bi-pc-display', 'title' => 'Обладнання', 'text' => 'Обладнання у філіях: за типами, філіями та брендами.'],
    ];
@endphp

<div class="grid grid-cols-1 gap-4 md:grid-cols-3">
    @foreach($reports as $report)
        <a href="{{ route($report['route']) }}" class="flex flex-col gap-2 rounded-lg border border-gray-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:bg-blue-50">
            <span class="flex items-center gap-2 font-medium text-gray-900">
                <i class="bi {{ $report['icon'] }} text-blue-600"></i>
                {{ $report['title'] }}
            </span>
            <span class="text-sm text-gray-600">{{ $report['text'] }}</span>
        </a>
    @endforeach
</div>
@endsection
