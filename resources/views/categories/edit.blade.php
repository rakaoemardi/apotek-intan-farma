@extends('layouts.app')

@section('title', 'Edit Kategori')

@section('content')

<div class="container-fluid">

    <h3 class="fw-bold mb-4">Edit Kategori Obat</h3>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form action="{{ route('categories.update', $category->id) }}"
                  method="POST">

                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Nama Kategori</label>

                    <input type="text"
                           name="name"
                           class="form-control"
                           value="{{ old('name', $category->name) }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Keterangan</label>

                    <textarea name="description"
                              class="form-control"
                              rows="4">{{ old('description', $category->description) }}</textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">Status Kategori</label>

                    <select name="is_active" class="form-select" required>
                        <option value="1"
                            {{ old('is_active', $category->is_active) == 1 ? 'selected' : '' }}>
                            Aktif
                        </option>

                        <option value="0"
                            {{ old('is_active', $category->is_active) == 0 ? 'selected' : '' }}>
                            Nonaktif
                        </option>
                    </select>
                </div>

                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save"></i> Simpan Perubahan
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