@extends('layouts.app')

@section('title', 'Редагування філії')

@section('content')
<div class="mx-auto max-w-xl rounded-lg border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
    <h2 class="mb-4 break-words text-lg font-semibold text-gray-900">{{ $branch->name }}</h2>

    <form method="POST" action="{{ route('branches.update', $branch) }}" class="flex flex-col gap-4">
        @csrf
        @method('PATCH')

        <div>
            <label for="name" class="mb-1 block text-sm font-medium text-gray-700">Назва філії</label>
            <input type="text" name="name" id="name" value="{{ old('name', $branch->name) }}" required maxlength="255"
                   class="w-full rounded-md border-gray-300 text-base shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
            @error('name')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        @if($isWarehouseBranch)
            <p class="rounded-md bg-yellow-50 px-3 py-2 text-sm text-yellow-800">
                Це філія складу: її можна перейменувати, але не можна деактивувати.
            </p>
        @else
            <div>
                <input type="hidden" name="is_active" value="0">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $branch->is_active))
                           class="rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500">
                    Активна
                </label>
                @error('is_active')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('branches.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Скасувати</a>
            <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Зберегти</button>
        </div>
    </form>
</div>
@endsection
