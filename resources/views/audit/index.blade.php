@extends('layouts.app')
@section('title', 'Audit Aktivitas')
@section('content')
<div class="container-fluid">
    <div class="mb-4"><h3 class="fw-bold mb-1">Audit Aktivitas Pengguna</h3><p class="text-muted mb-0">Riwayat tindakan yang berhasil sejak fitur audit diaktifkan.</p></div>
    @unless($ready)
        <div class="alert alert-warning">Audit belum aktif. Jalankan migrasi fitur setelah membuat backup database.</div>
    @else
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <form action="{{ route('audit.index') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-md-3"><label for="auditUser" class="form-label">Nama petugas</label><input type="search" name="user" id="auditUser" class="form-control" maxlength="100" value="{{ $filters['user'] ?? '' }}"></div>
                <div class="col-md-3"><label for="auditAction" class="form-label">Aktivitas</label><select id="auditAction" name="action" class="form-select"><option value="">Semua aktivitas</option>@foreach($labels as $key => $label)<option value="{{ $key }}" @selected(($filters['action'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-3"><label for="auditStart" class="form-label">Tanggal awal</label><input id="auditStart" type="date" name="start_date" class="form-control" value="{{ $filters['start_date'] ?? '' }}"></div>
                <div class="col-md-3"><label for="auditEnd" class="form-label">Tanggal akhir</label><input id="auditEnd" type="date" name="end_date" class="form-control" value="{{ $filters['end_date'] ?? '' }}"></div>
                <div class="col-12 d-flex flex-wrap gap-2"><button type="submit" class="btn btn-success">Tampilkan</button><a href="{{ route('audit.index') }}" class="btn btn-outline-secondary">Reset</a></div>
            </form>
        </div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small mb-3">Menampilkan {{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} dari {{ $logs->total() }} aktivitas.</div>
            <div class="table-responsive record-view"><table class="table align-middle table-hover">
                <thead class="table-light"><tr><th>Waktu</th><th>Petugas</th><th>Hak akses</th><th>Aktivitas</th><th>Referensi</th></tr></thead>
                <tbody>@forelse($logs as $log)
                    <tr><td>{{ $log->occurred_at->format('d/m/Y H:i:s') }}</td><td>{{ $log->user_name }}</td><td><span class="badge bg-secondary">{{ strtoupper($log->user_role) }}</span></td>
                    <td>{{ $labels[$log->action] ?? $log->action }}</td><td>{{ $log->target ?? '—' }}</td></tr>
                @empty<tr><td colspan="5" class="text-center text-muted">Belum ada aktivitas sesuai filter.</td></tr>@endforelse</tbody>
            </table></div>
            {{ $logs->links('pagination::bootstrap-5') }}
        </div></div>
    @endunless
</div>
@endsection
