@extends('layouts.app')

@section('title', 'Користувач ' . $user->name)

@section('content')
<div class="mx-auto max-w-2xl rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
    <h2 class="mb-4 text-lg font-semibold text-gray-900">{{ $user->name }}</h2>

    <form method="POST" action="{{ route('users.update', $user) }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')

        @include('users._form')

        <div class="flex justify-end gap-2">
            <a href="{{ route('users.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Назад</a>
            <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Зберегти</button>
        </div>
    </form>
</div>
@endsection
