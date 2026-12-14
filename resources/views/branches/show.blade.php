@extends('layouts.app')

@section('title', $branch->name)

@section('content')
@php
    $role = Auth::user()->role;
    $isWarehouseBranch = $branch->id === 6;
    $repairStatusLabels = ['нова' => 'Нова', 'в_роботі' => 'В роботі', 'виконана' => 'Виконана'];
    $repairStatusClasses = [
        'нова' => 'bg-yellow-100 text-yellow-800',
        'в_роботі' => 'bg-blue-100 text-blue-800',
        'виконана' => 'bg-green-100 text-green-800',
    ];
@endphp

<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="break-words text-lg font-semibold text-gray-900">{{ $branch->name }}</h2>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $branch->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                    {{ $branch->is_active ? 'Активна' : 'Неактивна' }}
                </span>
                @if($isWarehouseBranch)
                    <span class="inline-flex items-center rounded-full bg-yellow-100 px-2 py-0.5 text-xs font-medium text-yellow-800">Склад</span>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('branches.index') }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="bi bi-arrow-left"></i>
                До списку філій
            </a>
            @if($role === 'director')
                <a href="{{ route('branch-analytics.show', $branch) }}" class="inline-flex items-center gap-2 rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700">
                    <i class="bi bi-graph-up"></i>
                    Аналітика філії
                </a>
            @endif
            @if($role === 'admin')
                <a href="{{ route('cabinets.index') }}" class="inline-flex items-center gap-2 rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700">
                    <i class="bi bi-door-open"></i>
                    Кабінети та зміни
                </a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <a href="{{ route('repairs.index', ['branch_id' => $branch->id]) }}" class="block rounded-lg border border-gray-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:bg-blue-50">
            <div class="text-2xl font-semibold text-blue-600">{{ $branch->repair_requests_count }}</div>
            <div class="text-sm text-gray-600">Заявки на ремонт</div>
        </a>
        <a href="{{ route('cartridges.index', ['branch_id' => $branch->id]) }}" class="block rounded-lg border border-gray-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:bg-blue-50">
            <div class="text-2xl font-semibold text-yellow-600">{{ $branch->cartridge_replacements_count }}</div>
            <div class="text-sm text-gray-600">Заміни картриджів</div>
        </a>
        <a href="{{ route('inventory.index', ['branch_id' => $branch->id]) }}" class="block rounded-lg border border-gray-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:bg-blue-50">
            <div class="text-2xl font-semibold text-cyan-600">{{ $branch->inventory_count }}</div>
            <div class="text-sm text-gray-600">{{ $isWarehouseBranch ? 'Позиції складу' : 'Одиниці обладнання' }}</div>
        </a>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-2xl font-semibold text-gray-900">{{ $rooms->count() }}</div>
            <div class="text-sm text-gray-600">Кабінети з обладнанням</div>
            @if($branch->cabinets_count > 0)
                <div class="mt-1 text-xs text-gray-500">У довіднику кабінетів: {{ $branch->cabinets_count }}</div>
            @endif
        </div>
    </div>

    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
            <h3 class="font-medium text-gray-900">Кабінети та обладнання</h3>
            <a href="{{ route('inventory.index', ['branch_id' => $branch->id]) }}" class="text-sm font-medium text-blue-600 hover:text-blue-800">
                Весь інвентар філії
            </a>
        </div>

        @if($rooms->isEmpty())
            <div class="p-4 text-sm text-gray-500">У цій філії ще немає обладнання</div>
        @else
            <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach($rooms as $room)
                    <a href="{{ route('inventory.index', ['branch_id' => $branch->id, 'room_number' => $room->room_number]) }}"
                       class="flex items-center justify-between gap-3 rounded-md border border-gray-200 p-3 transition hover:border-blue-300 hover:bg-blue-50">
                        <span class="min-w-0 break-words font-medium text-gray-900">
                            {{ filled($room->room_number) ? 'Кабінет '.$room->room_number : 'Без кабінету' }}
                        </span>
                        <span class="shrink-0 text-right text-sm text-gray-600">
                            {{ $room->items_count }} поз.
                            @if((int) $room->total_quantity !== (int) $room->items_count)
                                <span class="block text-xs text-gray-500">{{ (int) $room->total_quantity }} од.</span>
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-3">
                <h3 class="font-medium text-gray-900">Обладнання за типами</h3>
            </div>

            @if($equipmentTypes->isEmpty())
                <div class="p-4 text-sm text-gray-500">Немає даних про обладнання</div>
            @else
                <ul class="flex flex-col divide-y divide-gray-100">
                    @foreach($equipmentTypes as $equipmentType)
                        <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                            <span class="min-w-0 break-words text-gray-900">{{ $equipmentType->equipment_type }}</span>
                            <span class="shrink-0 font-medium text-gray-700">{{ $equipmentType->items_count }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
                <h3 class="font-medium text-gray-900">Останні заявки на ремонт</h3>
                <a href="{{ route('repairs.index', ['branch_id' => $branch->id]) }}" class="text-sm font-medium text-blue-600 hover:text-blue-800">
                    Усі заявки
                </a>
            </div>

            @if($recentRepairs->isEmpty())
                <div class="p-4 text-sm text-gray-500">Заявок на ремонт ще не було</div>
            @else
                <div class="flex flex-col gap-3 p-4">
                    @foreach($recentRepairs as $repair)
                        <a href="{{ route('repairs.show', $repair) }}" class="block rounded-md border border-gray-200 p-3 transition hover:border-blue-300 hover:bg-blue-50">
                            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium text-gray-900">
                                    #{{ $repair->id }}@if(filled($repair->room_number)), каб. {{ $repair->room_number }}@endif
                                </span>
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $repairStatusClasses[$repair->status] ?? 'bg-gray-100 text-gray-600' }}">
                                    {{ $repairStatusLabels[$repair->status] ?? 'Невідомо' }}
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
</div>
@endsection
