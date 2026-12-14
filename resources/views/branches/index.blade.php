@extends('layouts.app')

@section('title', 'Філії')

@section('content')
@php
    $isAdmin = Auth::user()->role === 'admin';
@endphp

<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-gray-900">Філії</h2>
        @if($isAdmin)
            <a href="{{ route('branches.create') }}" class="inline-flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                <i class="bi bi-plus"></i>
                Додати філію
            </a>
        @endif
    </div>

    @if($branches->isEmpty())
        <div class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-500 shadow-sm">Філій ще не додано</div>
    @else
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach($branches as $branch)
                <div class="flex flex-col gap-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="break-words font-medium text-gray-900">{{ $branch->name }}</h3>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $branch->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $branch->is_active ? 'Активна' : 'Неактивна' }}
                                </span>
                                @if($branch->id === $warehouseBranchId)
                                    <span class="inline-flex items-center rounded-full bg-yellow-100 px-2 py-0.5 text-xs font-medium text-yellow-800">Склад</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('branches.show', $branch) }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                <i class="bi bi-eye"></i>
                                Перегляд
                            </a>
                            @if($isAdmin)
                                <a href="{{ route('branches.edit', $branch) }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <i class="bi bi-pencil"></i>
                                    Редагувати
                                </a>
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="min-w-0">
                            <div class="text-xl font-semibold text-blue-600">{{ $branch->repair_requests_count }}</div>
                            <div class="break-words text-xs text-gray-600">Заявки</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-xl font-semibold text-yellow-600">{{ $branch->cartridge_replacements_count }}</div>
                            <div class="break-words text-xs text-gray-600">Картриджі</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-xl font-semibold text-cyan-600">{{ $branch->inventory_count }}</div>
                            <div class="break-words text-xs text-gray-600">Інвентар</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
