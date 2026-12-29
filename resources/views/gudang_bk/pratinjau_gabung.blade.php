<x-theme.app title="{{ $title }}" table="Y" sizeCard="12">

    <x-slot name="cardHeader">
        <div class="row justify-content-end">
            <div class="col-lg-6">
                <h6 class="float-start mt-1">{{ $title }}</h6>
            </div>
        </div>
        @include('gudang_bk.nav')
    </x-slot>

    <x-slot name="cardBody">
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if (!$sudahCek)
            <p class="text-muted">
                Upload file Excel hasil Export yang sudah diisi kolom <b>Gabung ke ID</b>. Halaman ini hanya membaca file,
                tidak menyimpan apa pun. Kalau hasilnya sudah benar, lakukan Import seperti biasa.
            </p>
            <form action="{{ route('gudangBk.pratinjau_gabung') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-2 align-items-center">
                    <div class="col-lg-6">
                        <input type="file" name="file" class="form-control" accept=".xlsx" required>
                    </div>
                    <div class="col-lg-3">
                        <button type="submit" class="btn btn-primary">Cek file</button>
                    </div>
                </div>
            </form>
        @else
            @if ($galat)
                <div class="alert alert-danger">{{ $galat }}</div>
            @else
                <p class="text-muted">
                    Ada {{ $hasil->count() }} hasil gabung dari {{ $jumlahAsal }} barang asal. Selisih = gram hasil di Excel
                    dikurangi total gram barang asal. Selisih yang tidak nol perlu dicek sebelum Import.
                </p>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>ID Hasil</th>
                                <th>Grade</th>
                                <th>Lot baru</th>
                                <th class="text-end">Gram hasil (Excel)</th>
                                <th class="text-end">Jumlah asal</th>
                                <th class="text-end">Gram asal</th>
                                <th class="text-end">Selisih</th>
                                <th>Nota asal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($hasil as $h)
                                <tr>
                                    <td>{{ $h->id_hasil }}</td>
                                    <td>{{ $h->grade }}</td>
                                    <td>{{ $h->lot ?? '-' }}</td>
                                    <td class="text-end">
                                        {{ $h->ada_di_file ? number_format($h->gr_hasil, 0, ',', '.') : 'tidak ada di file' }}
                                    </td>
                                    <td class="text-end">{{ $h->jumlah }}</td>
                                    <td class="text-end">{{ number_format($h->gr_asal, 0, ',', '.') }}</td>
                                    <td class="text-end {{ $h->selisih !== null && abs($h->selisih) >= 1 ? 'text-danger fw-bold' : '' }}">
                                        {{ $h->selisih === null ? '-' : number_format($h->selisih, 0, ',', '.') }}
                                    </td>
                                    <td>{{ $h->nota }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <a href="{{ route('gudangBk.pratinjauGabungForm') }}" class="btn btn-secondary mt-3">Cek file lain</a>
        @endif
    </x-slot>
</x-theme.app>
