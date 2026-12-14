@extends('layouts.app')

@section('title', 'Звіт: заміна картриджів')

@section('content')
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">
            Період: {{ $dateFrom->format('d.m.Y') }} – {{ $dateTo->format('d.m.Y') }}.
            Усього замін: <span class="font-semibold text-gray-900">{{ $total }}</span>
        </p>
        <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <i class="bi bi-arrow-left"></i>
            Усі звіти
        </a>
    </div>

    @include('reports.partials.filter', ['routeName' => 'reports.cartridges', 'exportType' => 'cartridges'])

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        @include('reports.partials.breakdown', ['title' => 'За типами картриджів', 'rows' => $typeStats, 'emptyText' => 'За цей період замін немає'])
        @include('reports.partials.breakdown', ['title' => 'За філіями', 'rows' => $branchStats, 'emptyText' => 'За цей період замін немає'])
        @include('reports.partials.breakdown', ['title' => 'За днями', 'rows' => $dailyStats, 'emptyText' => 'За цей період замін немає', 'dates' => true])
    </div>

    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-100 px-4 py-3">
            <h3 class="font-medium text-gray-900">Останні заміни за період</h3>
            @if($total > $recentCartridges->count())
                <p class="text-xs text-gray-500">Показано {{ $recentCartridges->count() }} з {{ $total }}. Повний перелік — у файлі CSV.</p>
            @endif
        </div>

        @if($recentCartridges->isEmpty())
            <div class="p-4 text-sm text-gray-500">За цей період замін немає</div>
        @else
            <div class="grid grid-cols-1 gap-3 p-4 lg:grid-cols-2">
                @foreach($recentCartridges as $cartridge)
                    <a href="{{ route('cartridges.show', $cartridge) }}" class="block rounded-md border border-gray-200 p-3 transition hover:border-blue-300 hover:bg-blue-50">
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <span class="min-w-0 break-words font-medium text-gray-900">
                                {{ $cartridge->branch?->name ?? 'Без філії' }}@if(filled($cartridge->room_number)), каб. {{ $cartridge->room_number }}@endif
                            </span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $cartridge->replacement_date?->format('d.m.Y') }}</span>
                        </div>
                        <div class="break-words text-sm text-gray-600">{{ $cartridge->cartridge_type ?: 'Тип не вказано' }}</div>
                        @if(filled($cartridge->printer_info))
                            <div class="mt-1 break-words text-xs text-gray-500">{{ $cartridge->printer_info }}</div>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
