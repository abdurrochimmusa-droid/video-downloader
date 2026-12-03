@extends('layouts.app')

@section('title', 'Riwayat Unduhan — YTDownloader')

@section('content')
    <section class="section" style="margin-top:36px">
        <div class="container">
            <div class="sec-head">
                <h2><span class="idx">/</span>Riwayat unduhan</h2>
                <a href="{{ route('home') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus"></i> Unduhan baru
                </a>
            </div>

            <div class="filter-row">
                <a href="{{ route('downloads.index') }}" class="chip {{ !$status ? 'is-active' : '' }}">Semua</a>
                <a href="{{ route('downloads.index', ['status' => 'completed']) }}" class="chip {{ $status === 'completed' ? 'is-active' : '' }}">Selesai</a>
                <a href="{{ route('downloads.index', ['status' => 'downloading']) }}" class="chip {{ $status === 'downloading' ? 'is-active' : '' }}">Mengunduh</a>
                <a href="{{ route('downloads.index', ['status' => 'failed']) }}" class="chip {{ $status === 'failed' ? 'is-active' : '' }}">Gagal</a>
            </div>

            @if ($downloads->isEmpty())
                <div class="empty">
                    <i class="fa-solid fa-folder-open"></i>
                    <span>Belum ada unduhan pada kategori ini.</span>
                </div>
            @else
                <div class="table-wrap">
                    <table id="downloads-table">
                        <thead>
                            <tr>
                                <th>Judul</th>
                                <th>Platform</th>
                                <th>Format</th>
                                <th>Kualitas</th>
                                <th>Ukuran</th>
                                <th>Progres</th>
                                <th>Status</th>
                                <th class="row-action" style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($downloads as $d)
                                <tr data-id="{{ $d->id }}" data-status="{{ $d->status }}">
                                    <td>
                                        <div class="cell-title">
                                            <img src="{{ $d->thumbnail }}" alt="" onerror="this.style.visibility='hidden'">
                                            <div>
                                                <div class="t">{{ $d->title ?: $d->url }}</div>
                                                <div class="s">{{ $d->created_at->diffForHumans() }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @php $pi = ['youtube' => 'fa-brands fa-youtube', 'tiktok' => 'fa-brands fa-tiktok', 'instagram' => 'fa-brands fa-instagram'][$d->platform] ?? 'fa-solid fa-globe'; @endphp
                                        <span class="meta"><i class="{{ $pi }}"></i> {{ strtoupper($d->platform) }}</span>
                                    </td>
                                    <td>
                                        <span class="meta">
                                            <i class="fa-solid {{ $d->kind === 'audio' ? 'fa-headphones' : 'fa-film' }}"></i>
                                            {{ $d->kind === 'audio' ? 'MP3' : 'Video' }}
                                        </span>
                                    </td>
                                    <td class="mono">{{ $d->quality }}</td>
                                    <td class="mono">{{ $d->humanFileSize() ?? '—' }}</td>
                                    <td style="min-width:120px">
                                        <div class="bar"><span style="width:{{ $d->progress }}%"></span></div>
                                        <div class="row-meta mono" style="font-size:11px;color:var(--muted);margin-top:5px">{{ $d->progress }}%</div>
                                    </td>
                                    <td><span class="status-pill status-{{ $d->status }}" title="{{ $d->error }}"><i class="fa-solid {{ $d->statusIcon() }}"></i>{{ $d->statusLabel() }}</span></td>
                                    <td class="row-action" style="text-align:right;white-space:nowrap">
                                        @if ($d->status === 'completed')
                                            <a class="btn btn-success btn-sm" href="{{ route('downloads.file', $d->id) }}">
                                                <i class="fa-solid fa-download"></i> Simpan
                                            </a>
                                        @endif
                                        <form action="{{ route('downloads.destroy', $d->id) }}" method="POST" style="display:inline"
                                              onsubmit="return confirm('Hapus unduhan ini beserta filenya?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-danger btn-sm" type="submit" title="Hapus">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="pagination">
                    {{ $downloads->links('vendor.pagination.simple') }}
                </div>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/app.js') }}"></script>
    <script>window.YTD.startDownloads();</script>
@endpush
