@php
    $angka = fn($n) => $n === null ? '-' : number_format($n, 0, ',', '.');
    $jumlah = fn($baris) => array_sum(array_column($baris, 2));
    $persen = fn($i) => number_format($total[$i] ? ($selisih[$i] / $total[$i]) * 100 : 0, 1, ',', '.') . '%';
    $judul = [['Barang masuk', 'Barang sekarang di mana'], ['Biaya', 'Hasil']];
@endphp
<x-theme.app title="{{ $title }}" table="Y" sizeCard="12">

    <x-slot name="cardHeader">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h6 class="mt-1">{{ $title }} {{ date('d-m-Y', strtotime($dari)) }} s/d
                    {{ date('d-m-Y', strtotime($sampai)) }}</h6>
            </div>
            <div class="col-lg-6">

            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        @foreach ([[$masuk, $keluar]] as $i => $bagian)
            <div class="row {{ $i ? 'mt-4' : '' }}">
                @foreach ($bagian as $sisi => $baris)
                    <div class="col-lg-6">
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered">
                                <thead>
                                    <tr>
                                        <th class="dhead">{{ $judul[$i][$sisi] }}</th>
                                        <th class="dhead text-end">Gr</th>
                                        @if ($presiden)
                                            <th class="dhead text-end">Rp/gr</th>
                                            <th class="dhead text-end">Ttl Rp</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($baris as [$nama, $gr, $rp, $jenis])
                                        <tr @if ($jenis) class="baris-detail" style="cursor: pointer" @endif>
                                            <td>
                                                @if ($jenis)
                                                    <a href="#" class="buka-detail" data-nama="{{ $nama }}"
                                                        data-url="{{ route('laporanStok.detail', ['jenis' => $jenis, 'dari' => $dari, 'sampai' => $sampai]) }}"
                                                        data-bs-toggle="modal" data-bs-target="#detailStok">{{ $nama }}</a>
                                                @else
                                                    {{ $nama }}
                                                @endif
                                            </td>
                                            <td class="text-end">{{ $angka($gr) }}</td>
                                            @if ($presiden)
                                                <td class="text-end">{{ $angka($gr > 0 ? $rp / $gr : null) }}</td>
                                                <td class="text-end">{{ $angka($rp) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                                @if ($i === 0)
                                    <tfoot>
                                        <tr>
                                            <th>Total</th>
                                            <th class="text-end">{{ $angka($total[0]) }}</th>
                                            @if ($presiden)
                                                <th></th>
                                                <th class="text-end">{{ $angka($total[1]) }}</th>
                                            @endif
                                        </tr>
                                    </tfoot>
                                @elseif ($presiden)
                                    <tfoot>
                                        <tr>
                                            <th colspan="3">Total</th>
                                            <th class="text-end">
                                                {{ array_filter(array_column($baris, 2), fn($n) => $n !== null) ? $angka($jumlah($baris)) : '-' }}
                                            </th>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
        @if ($presiden)
            <form method="POST" action="{{ route('laporanStok.tutupBuku') }}" class="mt-3">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-lg-3">
                        <label class="form-label">Tanggal saldo awal</label>
                        <input type="date" name="tanggal" class="form-control" required>
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label">Gram (gudang bk)</label>
                        <input type="number" step="0.001" min="0" name="gr" class="form-control" required>
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label">Rupiah</label>
                        <input type="number" step="0.01" min="0" name="rp" class="form-control" required>
                    </div>
                    <div class="col-lg-2">
                        <button type="submit" class="btn btn-warning">Simpan saldo awal</button>
                    </div>
                </div>
            </form>
            @if ($daftarTutup->count())
                <p class="small text-muted mt-2 mb-0">
                    Tutup buku tersimpan:
                    @foreach ($daftarTutup as $t)
                        {{ date('d-m-Y', strtotime($t->tanggal)) }} (disimpan {{ date('d-m-Y H:i', strtotime($t->created_at)) }}){{ $loop->last ? '' : ', ' }}
                    @endforeach
                </p>
            @endif
        @endif
        <small class="text-muted">
            Periode memakai tanggal nota pembelian, sedangkan posisi barangnya adalah posisi hari ini.
            Stok awal = barang sebelum tanggal dari yang masih ada sekarang, dihitung di kiri dan kanan.
            Proses termasuk pembelian in bk yang barangnya tidak tercatat di buku campur.
            Reject/jual hanya barang yang masih tampil di gudang Reject. Barang hapus (gabung = Y) dihitung sebagai stok di kanan.
            Selisih plus berarti ada stok yang belum tercatat di kolom mana pun, selisih minus berarti ada barang yang terhitung dua kali.
            Klik baris untuk melihat detailnya. Tanda - berarti datanya belum ada.
            Pembelian blm masuk bk: {{ $jumlahNota }} nota, {{ $notaTanpaHarga }} di antaranya
            belum ada harga.
        </small>

        <x-theme.modal title="Detail" idModal="detailStok" btnSave="T" size="modal-xl">
            <p class="detail-info" role="status"></p>
            <div class="table-responsive detail-isi"></div>
        </x-theme.modal>
    </x-slot>

    @section('scripts')
        <script>
            $(document).ready(function() {
                const modal = $('.modal#detailStok');
                const angka = (n) => Number(n || 0).toLocaleString('id-ID', {
                    maximumFractionDigits: 0
                });
                const teks = $.fn.dataTable.render.text().display;
                let urutan = 0;

                $(document).on('click', '.baris-detail', function(e) {
                    if (!$(e.target).closest('.buka-detail').length) {
                        $(this).find('.buka-detail')[0].click();
                    }
                });

                $(document).on('click', '.buka-detail', function(e) {
                    e.preventDefault();
                    const permintaan = ++urutan;
                    const info = modal.find('.detail-info').text('Memuat data...');
                    const isi = modal.find('.detail-isi').empty();
                    modal.find('.modal-title').text('Detail ' + $(this).data('nama'));

                    $.getJSON($(this).data('url')).done(function(r) {
                        // Abaikan jawaban lama kalau baris lain sudah diklik
                        if (permintaan !== urutan) return;

                        const total = (tipe) => {
                            const i = r.kolom.findIndex((k) => k.tipe === tipe);
                            return i < 0 ? null : r.data.reduce((t, d) => t + Number(d[i] || 0), 0);
                        };
                        const gram = total('gram');
                        const rp = total('total_rp');
                        info.text(angka(r.data.length) + ' baris' +
                            (gram === null ? '' : ' | Total ' + angka(gram) + ' gr') +
                            (rp === null ? '' : ' | Total Rp ' + angka(rp)));

                        $('<table class="table table-hover table-bordered" width="100%"></table>').appendTo(isi).DataTable({
                            data: r.data,
                            deferRender: true,
                            pageLength: 25,
                            order: [],
                            columns: r.kolom.map((k) => k.tipe === 'teks' ? {
                                title: k.judul,
                                render: {
                                    display: teks
                                }
                            } : {
                                title: k.judul,
                                className: 'text-end',
                                render: (d, t) => t === 'display' ? angka(d) : Number(d || 0)
                            }),
                        });
                    }).fail(function() {
                        if (permintaan === urutan) info.text('Detail gagal dimuat, coba klik lagi.');
                    });
                });
            });
        </script>
    @endsection
</x-theme.app>
