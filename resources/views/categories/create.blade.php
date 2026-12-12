@extends('layouts.app')

@section('title', 'Tambah Kategori')

@section('content')

<div class="container-fluid">

    <h3 class="fw-bold mb-4">Tambah Kategori Obat</h3>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form action="{{ route('categories.store') }}" method="POST">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Nama Kategori</label>

                    <input type="text"
                           name="name"
                           class="form-control"
                           value="{{ old('name') }}"
                           placeholder="Contoh: Obat Bebas"
                           required>

                    @error('name')
                        <small class="text-danger">{{ $message }}</small>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label">Keterangan</label>

                    <textarea name="description"
                              class="form-control"
                              rows="4"
                              placeholder="Keterangan kategori">{{ old('description') }}</textarea>
                </div>

                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save"></i> Simpan Kategori
                </button>

                <a href="{{ route('categories.index') }}"
                   class="btn btn-secondary">
                    Kembali
                </a>

            </form>

        </div>
    </div>

</div>

@endsection