@extends('layouts.app')

@section('title', 'Звіт: заявки на ремонт')

@section('content')
@php
    $statusLabels = ['нова' => 'Нова', 'в_роботі' => 'В роботі', 'виконана' => 'Виконана'];
    $statusClasses = [
        'нова' => 'bg-yellow-100 text-yellow-800',
        'в_роботі' => 'bg-blue-100 text-blue-800',
        'виконана' => 'bg-green-100 text-green-800',
    ];
@endphp

<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Період: {{ $dateFrom->format('d.m.Y') }} – {{ $dateTo->format('d.m.Y') }}</p>
        <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <i class="bi bi-arrow-left"></i>
            Усі звіти
        </a>
    </div>

    @include('reports.partials.filter', ['routeName' => 'reports.repairs', 'exportType' => 'repairs'])

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-2xl font-semibold text-gray-900">{{ $stats['total'] }}</div>
            <div class="text-sm text-gray-600">Усього заявок</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-2xl font-semibold text-yellow-600">{{ $stats['new'] }}</div>
            <div class="text-sm text-gray-600">Нові</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-2xl font-semibold text-blue-600">{{ $stats['in_progress'] }}</div>
            <div class="text-sm text-gray-600">В роботі</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-2xl font-semibold text-green-600">{{ $stats['completed'] }}</div>
            <div class="text-sm text-gray-600">Виконані</div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-3">
                <h3 class="font-medium text-gray-900">За філіями</h3>
            </div>

            @if($branchStats->isEmpty())
                <div class="p-4 text-sm text-gray-500">За цей період заявок немає</div>
            @else
                <ul class="flex flex-col divide-y divide-gray-100">
                    @foreach($branchStats as $branchName => $branchStat)
                        <li class="flex flex-col gap-1 px-4 py-2 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <span class="min-w-0 break-words font-medium text-gray-900">{{ $branchName }}</span>
                                <span class="shrink-0 font-medium text-gray-700">{{ $branchStat['total'] }}</span>
                            </div>
                            <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500">
                                <span>Нові: {{ $branchStat['new'] }}</span>
                                <span>В роботі: {{ $branchStat['in_progress'] }}</span>
                                <span>Виконані: {{ $branchStat['completed'] }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @include('reports.partials.breakdown', ['title' => 'За днями', 'rows' => $dailyStats, 'emptyText' => 'За цей період заявок немає', 'dates' => true])
    </div>

    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-100 px-4 py-3">
            <h3 class="font-medium text-gray-900">Останні заявки за період</h3>
            @if($stats['total'] > $recentRepairs->count())
                <p class="text-xs text-gray-500">Показано {{ $recentRepairs->count() }} з {{ $stats['total'] }}. Повний перелік — у файлі CSV.</p>
            @endif
        </div>

        @if($recentRepairs->isEmpty())
            <div class="p-4 text-sm text-gray-500">За цей період заявок немає</div>
        @else
            <div class="grid grid-cols-1 gap-3 p-4 lg:grid-cols-2">
                @foreach($recentRepairs as $repair)
                    <a href="{{ route('repairs.show', $repair) }}" class="block rounded-md border border-gray-200 p-3 transition hover:border-blue-300 hover:bg-blue-50">
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <span class="min-w-0 break-words font-medium text-gray-900">
                                #{{ $repair->id }} · {{ $repair->branch?->name ?? 'Без філії' }}@if(filled($repair->room_number)), каб. {{ $repair->room_number }}@endif
                            </span>
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $statusClasses[$repair->status] ?? 'bg-gray-100 text-gray-600' }}">
                                {{ $statusLabels[$repair->status] ?? 'Невідомо' }}
                            </span>
                        </div>
                        <div class="break-words text-sm text-gray-600">{{ \Illuminate\Support\Str::limit($repair->description, 120) }}</div>
                        <div class="mt-1 text-xs text-gray-500">{{ $repair->created_at?->format('d.m.Y H:i') }}</div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
