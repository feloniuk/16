@extends('layouts.app')

@section('title', 'Звіт: обладнання')

@section('content')
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">
            Обладнання у філіях (без складу). Усього позицій: <span class="font-semibold text-gray-900">{{ $total }}</span>
        </p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="bi bi-arrow-left"></i>
                Усі звіти
            </a>
            <a href="{{ route('reports.export', ['type' => 'inventory']) }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="bi bi-download"></i>
                CSV
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-3">
                <h3 class="font-medium text-gray-900">За філіями</h3>
            </div>

            @if($branchStats->isEmpty())
                <div class="p-4 text-sm text-gray-500">Обладнання ще не додано</div>
            @else
                <ul class="flex max-h-96 flex-col divide-y divide-gray-100 overflow-y-auto">
                    @foreach($branchStats as $branchStat)
                        <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                            <span class="min-w-0">
                                @if($branchStat['branch_id'])
                                    <a href="{{ route('branches.show', $branchStat['branch_id']) }}" class="break-words font-medium text-blue-600 hover:text-blue-800">{{ $branchStat['name'] }}</a>
                                @else
                                    <span class="break-words font-medium text-gray-900">{{ $branchStat['name'] }}</span>
                                @endif
                                <span class="block text-xs text-gray-500">Типів обладнання: {{ $branchStat['types'] }}</span>
                            </span>
                            <span class="shrink-0 font-medium text-gray-700">{{ $branchStat['total'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @include('reports.partials.breakdown', ['title' => 'За типами обладнання', 'rows' => $typeStats, 'emptyText' => 'Обладнання ще не додано'])
        @include('reports.partials.breakdown', ['title' => 'Топ-10 брендів', 'rows' => $brandStats, 'emptyText' => 'Бренди не вказано'])
    </div>
</div>
@endsection
