@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Pergerakan Stok</h1>

    <table class="table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Obat</th>
                <th>Tipe</th>
                <th>Jumlah</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr>
                    <td>{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $movement->medicine->name ?? '-' }}</td>
                    <td>{{ $movement->type }}</td>
                    <td>{{ $movement->quantity }}</td>
                    <td>{{ $movement->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection