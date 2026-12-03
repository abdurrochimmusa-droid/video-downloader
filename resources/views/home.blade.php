@extends('layouts.app')

@section('title', 'YTDownloader — Unduh YouTube, TikTok, Instagram & MP3')

@section('content')
    <section class="hero">
        <div class="container">
            <div class="hero-grid">
                <div>
                    <p class="kicker"><i class="fa-solid fa-terminal"></i>&nbsp; Pengunduh media berbasis yt-dlp</p>
                    <h1>Unduh video dari <u>YouTube, TikTok &amp; Instagram</u> atau konversi ke MP3.</h1>
                    <p class="lede">
                        Tempel satu tautan, pilih resolusi atau bitrate yang tersedia, lalu unduh.
                        Video disatukan dan audio dikonversi otomatis menggunakan FFmpeg.
                    </p>
                </div>

                <aside class="side-note">
                    <h4>Status mesin</h4>
                    <ul>
                        <li>
                            <i class="fa-solid fa-gear"></i>
                            <span>yt-dlp <b>{{ $ytdlpVersion ?? 'tidak terdeteksi' }}</b></span>
                        </li>
                        <li>
                            @if ($ffmpegOk)
                                <i class="fa-solid fa-circle-check ok"></i>
                                <span>FFmpeg <b>siap</b> — merge &amp; MP3</span>
                            @else
                                <i class="fa-solid fa-circle-xmark off"></i>
                                <span>FFmpeg <b>tidak ditemukan</b></span>
                            @endif
                        </li>
                        <li>
                            <i class="fa-solid fa-list-check"></i>
                            <span>Antrian <b>database</b> aktif</span>
                        </li>
                    </ul>
                </aside>
            </div>

            <div class="searchbar">
                <form id="info-form" autocomplete="off">
                    <label class="lbl" for="url-input">Tautan media</label>
                    <div class="field-row">
                        <div class="field">
                            <i class="fa-solid fa-link"></i>
                            <input type="text" id="url-input" name="url"
                                   placeholder="https://www.youtube.com/watch?v=..." required>
                        </div>
                        <button type="submit" class="btn btn-primary" id="info-btn">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <span class="btn-label">Periksa</span>
                        </button>
                    </div>
                </form>
                <div id="info-error" class="alert alert-error hidden" style="margin-top:14px"></div>
                <p class="help">Hanya konten publik. Instagram/TikTok tertentu memerlukan cookie akun.</p>
            </div>

            <div class="plat-row">
                <span class="ptag yt"><i class="fa-brands fa-youtube"></i> YouTube</span>
                <span class="ptag tt"><i class="fa-brands fa-tiktok"></i> TikTok</span>
                <span class="ptag ig"><i class="fa-brands fa-instagram"></i> Instagram</span>
                <span class="ptag ac"><i class="fa-solid fa-headphones"></i> Konversi MP3</span>
                <span class="ptag"><i class="fa-solid fa-sliders"></i> Pilih kualitas</span>
            </div>

            <div class="specbar">
                <div class="spec">
                    <div class="n" id="stat-total">{{ $stats['total'] }}</div>
                    <div class="t">Total unduhan</div>
                </div>
                <div class="spec">
                    <div class="n" id="stat-done">{{ $stats['completed'] }}</div>
                    <div class="t">Selesai</div>
                </div>
                <div class="spec">
                    <div class="n" id="stat-active">{{ $stats['active'] }}</div>
                    <div class="t">Sedang diproses</div>
                </div>
            </div>
        </div>
    </section>

    {{-- Hasil metadata --}}
    <section class="section hidden" id="result-section">
        <div class="container">
            <div class="sec-head">
                <h2><span class="idx">01</span>Pilih format &amp; kualitas</h2>
                <button class="btn btn-subtle btn-sm" id="reset-btn" type="button">
                    <i class="fa-solid fa-rotate-left"></i> Ganti tautan
                </button>
            </div>

            <div class="panel">
                <div class="media">
                    <div class="thumb-frame">
                        <img id="r-thumb" alt="thumbnail" src="">
                    </div>
                    <div>
                        <h3 id="r-title">—</h3>
                        <div class="meta-row">
                            <span class="meta" id="r-platform"><i class="fa-solid fa-globe"></i> —</span>
                            <span class="meta" id="r-uploader"><i class="fa-solid fa-user"></i> —</span>
                            <span class="meta" id="r-duration"><i class="fa-regular fa-clock"></i> —</span>
                        </div>

                        <div class="segmented">
                            <button class="tab is-active" data-tab="video" type="button">
                                <i class="fa-solid fa-film"></i> Video
                            </button>
                            <button class="tab" data-tab="audio" type="button">
                                <i class="fa-solid fa-headphones"></i> MP3
                            </button>
                        </div>

                        <div id="pane-video">
                            <div class="qgrid" id="video-options"></div>
                        </div>
                        <div id="pane-audio" class="hidden">
                            <div class="qgrid" id="audio-options"></div>
                            <p class="help">Audio diambil dari sumber terbaik lalu dikonversi ke MP3 oleh FFmpeg.</p>
                        </div>

                        <div style="margin-top:18px">
                            <button class="btn btn-primary" id="start-btn" type="button">
                                <i class="fa-solid fa-download"></i>
                                <span class="btn-label">Mulai unduh</span>
                            </button>
                        </div>
                        <div id="start-error" class="alert alert-error hidden" style="margin-top:14px"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Sedang diproses --}}
    <section class="section" id="active-section">
        <div class="container">
            <div class="sec-head">
                <h2><span class="idx">02</span>Sedang diproses</h2>
            </div>
            <div class="dl-list" id="active-list">
                <div class="empty">
                    <i class="fa-solid fa-inbox"></i>
                    <span>Belum ada unduhan aktif. Tempel tautan di atas untuk mulai.</span>
                </div>
            </div>
        </div>
    </section>

    {{-- Riwayat singkat --}}
    <section class="section">
        <div class="container">
            <div class="sec-head">
                <h2><span class="idx">03</span>Unduhan terbaru</h2>
                <a href="{{ route('downloads.index') }}" class="btn btn-subtle btn-sm">
                    Lihat semua <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>
            <div class="dl-list" id="recent-list">
                @forelse ($recent as $d)
                    <div class="dl-item" data-id="{{ $d->id }}">
                        <img class="mini-thumb" src="{{ $d->thumbnail }}" alt="" onerror="this.style.visibility='hidden'">
                        <div>
                            <div class="dl-title">{{ $d->title ?: $d->url }}</div>
                            <div class="bar"><span style="width: {{ $d->progress }}%"></span></div>
                            <div class="pm">
                                <span class="pm-left">
                                    <i class="fa-solid {{ $d->kind === 'audio' ? 'fa-headphones' : 'fa-film' }}"></i>
                                    {{ $d->quality }} · {{ $d->kind === 'audio' ? 'MP3' : 'Video' }}
                                </span>
                                <span class="pm-right">{{ $d->humanFileSize() ?? '' }}</span>
                            </div>
                        </div>
                        <div class="dl-actions">
                            <span class="status-pill status-{{ $d->status }}">
                                <i class="fa-solid {{ $d->statusIcon() }}"></i>{{ $d->statusLabel() }}
                            </span>
                            @if ($d->status === 'completed')
                                <a class="btn btn-success btn-sm" href="{{ route('downloads.file', $d->id) }}">
                                    <i class="fa-solid fa-download"></i> Simpan
                                </a>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="empty">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        <span>Belum ada riwayat unduhan.</span>
                    </div>
                @endforelse
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/app.js') }}"></script>
    <script>window.YTD.startHome();</script>
@endpush
