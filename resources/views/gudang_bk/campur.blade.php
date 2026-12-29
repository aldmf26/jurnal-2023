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
        <p class="text-muted">
            Barang yang digabung ke satu lot. Gram hasil diisi di Excel. Selisih = gram hasil dikurangi total gram barang asal.
            Selisih 0 berarti gram hasil sudah sama dengan jumlah barang asal.
        </p>

        <a href="{{ route('gudangBk.pratinjauGabungForm') }}" class="btn btn-outline-primary btn-sm float-end">Cek file sebelum Import</a>

        <h6 class="mt-3">Hasil gabung</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-hover">
                <thead>
                    <tr>
                        <th>ID Hasil</th>
                        <th>Grade</th>
                        <th class="text-end">Gram hasil</th>
                        <th class="text-end">Jumlah asal</th>
                        <th class="text-end">Gram asal</th>
                        <th class="text-end">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($hasil as $h)
                        <tr>
                            <td>{{ $h->id_hasil }}</td>
                            <td>{{ $h->grade }}</td>
                            <td class="text-end">{{ number_format($h->gr_hasil, 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($h->jumlah, 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($h->gr_asal, 0, ',', '.') }}</td>
                            <td class="text-end {{ abs($h->selisih) < 1 ? '' : 'text-danger fw-bold' }}">
                                {{ number_format($h->selisih, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center">Belum ada barang yang digabung.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h6 class="mt-4">Barang asal</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-hover">
                <thead>
                    <tr>
                        <th>ID Hasil</th>
                        <th>ID Asal</th>
                        <th>No Nota</th>
                        <th>Grade</th>
                        <th class="text-end">Gram asal</th>
                        <th>Tgl gabung</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($asal as $a)
                        <tr>
                            <td>{{ $a->id_hasil }}</td>
                            <td>{{ $a->id_asal }}</td>
                            <td>{{ $a->no_nota }}</td>
                            <td>{{ $a->nm_grade }}</td>
                            <td class="text-end">{{ number_format($a->gr_asal, 0, ',', '.') }}</td>
                            <td>{{ $a->tgl_gabung }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-slot>
</x-theme.app>