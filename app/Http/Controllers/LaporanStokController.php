<?php

namespace App\Http\Controllers;

use App\Models\GudangBkModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LaporanStokController extends Controller
{
    private const AKUN_GAJI = 41; // BIAYA GAJI KARYAWAN

    private const AWAL = '2026-01-01'; // Nota pembelian di aplikasi baru ada mulai tanggal ini

    // jenis detail => [gudang, sudah ada harga, termasuk barang gabung = Y]
    private const SEMUA = ['1900-01-01', '2999-12-31']; // rentang untuk semua tanggal

    private const STOK = [
        'bk' => ['bk', true, false],
        'reject' => ['reject', null, false], // barang gabung = Y tidak dihitung di sini
        'proses' => ['produksi', null, false],
    ];

    // jenis detail pembelian => syarat nota
    private const PEMBELIAN = [
        'pembelian_bk' => ['in_bk' => 'T'],
        'pembelian_in_bk' => ['in_bk' => 'Y'],
        'in_bk_wip' => ['in_bk' => 'Y', 'tercatat' => 0],
    ];

    private array $periode;

    public function __construct(Request $r)
    {
        // tanpa filter tanggal: periode dimulai sehari setelah tutup buku terakhir, sampai hari ini
        $tutup = DB::table('tutup_buku')->orderByDesc('tanggal')->value('tanggal');
        $dari = $tutup ? date('Y-m-d', strtotime($tutup . ' +1 day')) : self::AWAL;
        $this->periode = [$dari, date('Y-m-d')];
    }

    public function index()
    {
        $tutup = $this->tutupTerakhir();
        $semua = $tutup ? self::SEMUA : null;
        $awal = $tutup ? $this->saldoTutup($tutup) : $this->stokAwal();
        $belumMasuk = $this->pembelianBelumMasukBk($semua);
        $gaji = $this->jurnalGaji()
            ->selectRaw('SUM(debit - kredit) as ttl_rp, MIN(tgl) as dari, MAX(tgl) as sampai')
            ->first();

        // setelah tutup buku, stok sekarang tidak difilter tanggal (posisi barang hari ini)
        $p = $tutup ? null : $this->periode;
        $bk = GudangBkModel::stokTotal(...[...self::STOK['bk'], $p]);
        $reject = GudangBkModel::stokTotal(...[...self::STOK['reject'], $p]);
        $proses = GudangBkModel::stokTotal(...[...self::STOK['proses'], $p]);
        $gabungY = GudangBkModel::gabungYTotal($p);

        $pembelian = $this->pembelian();
        $baris = fn($nama, $jenis) => [
            $nama,
            $this->saring($pembelian, $jenis)->sum('gr'),
            $this->saring($pembelian, $jenis)->sum('ttl_rp'),
            $jenis,
        ];

        // Nota in bk yang barangnya tidak tercatat di buku campur dihitung sebagai Proses
        $inBk = $this->saring($pembelian, 'in_bk_wip');
        $proses->gr += $inBk->sum('gr');
        $proses->ttl_rp += $inBk->sum('ttl_rp');

        $pbBk = $baris('Pembelian bk', 'pembelian_bk');
        $pbInBk = $baris('Pembelian in bk', 'pembelian_in_bk');
        $masuk = [
            [$this->labelAwal($tutup), $awal->gr, $awal->rp, $tutup ? null : 'awal'],
            $pbBk,
            $pbInBk,
        ];
        $sekarang = [
            ['Stok sekarang', $bk->gr, $bk->ttl_rp, 'bk'],
            ['Pembelian belum grading', $belumMasuk->sum('gr'), $belumMasuk->sum('ttl_rp'), 'belum_masuk'],
            ['Proses', $proses->gr, $proses->ttl_rp, 'proses'],
            ['Reject', $reject->gr, $reject->ttl_rp, 'reject'],
        ];
        // setelah tutup buku: saldo masuk Stok sekarang; Proses, Reject, dan Barang hapus hanya berisi perpindahan sesudah tutup
        if ($tutup) {
            $sekarang = $this->sekarangSetelahTutup($tutup, $pembelian);
        }

        $total = [array_sum(array_column($masuk, 1)), array_sum(array_column($masuk, 2))];
        $selisih = [
            $total[0] - array_sum(array_column($sekarang, 1)),
            $total[1] - array_sum(array_column($sekarang, 2)),
        ];

        return view('gudang_bk.laporan_stok', [
            'title' => 'Laporan Stok',
            'dari' => $this->periode[0],
            'sampai' => $this->periode[1],
            'awal' => self::AWAL,
            'presiden' => $this->presiden(),
            'daftarTutup' => DB::table('tutup_buku')->orderByDesc('tanggal')->get(),
            'gabungY' => $gabungY,
            'jumlahNota' => $belumMasuk->count(),
            'notaTanpaHarga' => $belumMasuk->where('ttl_rp', 0)->count(),
            'gaji' => $gaji,
            // [nama, gram, total rupiah, jenis detail]; null = datanya belum ada di aplikasi ini
            'masuk' => $masuk,
            'keluar' => $sekarang,
            'total' => $total,
            'selisih' => $selisih,
            'biaya' => [
                ['Proses', $proses->gr, $proses->ttl_rp, 'proses'],
                ['Cost Gaji', null, $gaji->ttl_rp, $this->presiden() ? 'gaji' : null],
                ['Cost Operasional', null, null, null],
            ],
            'hasil' => [
                ['Sdh Kirim', null, null, null],
                ['Siap kirim', null, null, null],
                ['Masih proses', null, null, null],
                ['Masih baku', null, null, null],
            ],
        ]);
    }

    /**
     * Detail sesudah tutup buku. Sumber datanya sama dengan sisi kanan:
     * Stok sekarang = barang bk sekarang; Proses dan Reject = perpindahan sesudah tutup buku (+ in bk untuk Proses);
     * Pembelian belum grading = nota sesudah tutup buku yang belum tercatat di buku campur.
     */
    private function detailSetelahTutup(string $jenis, object $t): array
    {
        $kolomBarang = [
            ['ID', 'id_buku_campur', 'teks'], ['Buku', 'buku', 'teks'], ['Tgl Nota', 'tgl_nota', 'teks'],
            ['Date', 'tgl', 'teks'], ['Grade', 'nm_grade', 'teks'], ['Pcs', 'pcs', 'angka'], ['Gram', 'gr', 'gram'],
            ['Rp/Gr', 'rupiah', 'rp'], ['Ttl Rp', 'ttl_rp', 'total_rp'], ['Lot', 'no_lot', 'teks'],
            ['Partai Herry', 'ket', 'teks'], ['Partai Sinta', 'ket2', 'teks'],
        ];

        if ($jenis === 'bk') {
            $data = GudangBkModel::stokDetail(...[...self::STOK['bk'], null])->each(function ($d) {
                $d->ttl_rp = $d->gr * $d->rupiah;
            });

            return [$kolomBarang, $data];
        }

        if ($jenis === 'belum_masuk') {
            $kolom = [
                ['Date', 'tgl', 'teks'], ['No Nota', 'no_nota', 'teks'], ['Lot', 'no_lot', 'teks'],
                ['Suplier', 'suplier', 'teks'], ['Status', 'status', 'teks'], ['Gram', 'gr', 'gram'],
                ['Ttl Rp', 'ttl_rp', 'total_rp'],
            ];
            $data = $this->pembelian()
                ->where('in_bk', 'T')->where('tercatat', 0)
                ->map(fn($d) => (object) [
                    'tgl' => $d->tgl, 'no_nota' => $d->no_nota, 'no_lot' => $d->no_lot, 'suplier' => $d->suplier,
                    'status' => 'Belum grading', 'gr' => $d->gr, 'ttl_rp' => $d->ttl_rp,
                ])->values();

            return [$kolom, $data];
        }

        // reject / proses: barang yang dipindah ke gudang itu sesudah tutup buku
        $ke = $jenis === 'reject' ? 'reject' : 'produksi';
        $data = DB::table('perpindahan_gudang as p')
            ->leftJoin('buku_campur as a', 'a.id_buku_campur', '=', 'p.id_buku_campur')
            ->leftJoin('grade as b', 'b.id_grade', '=', 'a.id_grade')
            ->leftJoin('invoice_bk as i', 'i.no_nota', '=', 'a.no_nota')
            ->where('p.tgl', '>', $t->tanggal)
            ->where('p.ke', $ke)
            ->orderBy('p.id')
            ->selectRaw("p.id_buku_campur, CONCAT('Pindah dari ', COALESCE(p.dari, '-')) as asal, a.no_lot,
                b.nm_grade, a.no_nota as buku, p.tgl, COALESCE(i.tgl, p.tgl) as tgl_nota, NULL as pcs,
                p.gr, p.rupiah, a.ket, a.ket2")
            ->get()
            ->each(fn($d) => $d->ttl_rp = $d->gr * $d->rupiah);

        if ($jenis === 'proses') {
            $inBk = $this->saring($this->pembelian(), 'in_bk_wip')->map(fn($d) => (object) [
                'id_buku_campur' => null, 'asal' => "In bk ($d->no_nota)", 'buku' => $d->no_lot, 'tgl_nota' => $d->tgl,
                'tgl' => $d->tgl, 'nm_grade' => $d->suplier, 'pcs' => null, 'gr' => $d->gr,
                'rupiah' => $d->gr > 0 ? $d->ttl_rp / $d->gr : 0, 'ttl_rp' => $d->ttl_rp, 'no_lot' => $d->no_lot,
                'ket' => $d->ket, 'ket2' => null,
            ]);
            $data = $inBk->concat($data)->values();
        }

        return [array_merge([['ID', 'id_buku_campur', 'teks'], ['Asal', 'asal', 'teks']], array_slice($kolomBarang, 1)), $data];
    }
    public function detail(string $jenis)
    {
        // sesudah tutup buku, detail mengikuti sisi kanan
        $tutup = $this->tutupTerakhir();
        if ($tutup && in_array($jenis, ['bk', 'reject', 'proses', 'belum_masuk'], true)) {
            [$kolom, $data] = $this->detailSetelahTutup($jenis, $tutup);
        }
        // [judul kolom, nama field, tipe]; tipe rp hanya dikirim ke presiden
        elseif (isset(self::STOK[$jenis]) || $jenis === 'gabung') {
            $kolom = [
                ['ID', 'id_buku_campur', 'teks'], ['Buku', 'buku', 'teks'], ['Tgl Nota', 'tgl_nota', 'teks'],
                ['Date', 'tgl', 'teks'],
                ['Grade', 'nm_grade', 'teks'], ['Pcs', 'pcs', 'angka'], ['Gram', 'gr', 'gram'],
                ['Rp/Gr', 'rupiah', 'rp'], ['Ttl Rp', 'ttl_rp', 'total_rp'], ['Lot', 'no_lot', 'teks'],
                ['Partai Herry', 'ket', 'teks'], ['Partai Sinta', 'ket2', 'teks'],
            ];
            $data = ($jenis === 'gabung'
                ? GudangBkModel::gabungYQuery($this->periode)->orderBy('id_buku_campur')->get()
                : GudangBkModel::stokDetail(...[...self::STOK[$jenis], $this->periode]))
                ->each(function ($d) {
                    $d->ttl_rp = $d->gr * $d->rupiah;
                    $d->asal = $d->gabung === 'Y' ? "gabung = Y ($d->gudang)" : 'Reject/jual';
                });
            if ($jenis === 'proses') {
                $data = $this->saring($this->pembelian(), 'in_bk_wip')->map(fn($d) => (object) [
                    'id_buku_campur' => null, 'asal' => "In bk ($d->no_nota)", 'buku' => $d->no_lot, 'tgl_nota' => $d->tgl,
                    'tgl' => $d->tgl, 'nm_grade' => $d->suplier, 'pcs' => null, 'gr' => $d->gr,
                    'rupiah' => $d->gr > 0 ? $d->ttl_rp / $d->gr : 0, 'ttl_rp' => $d->ttl_rp, 'no_lot' => $d->no_lot,
                    'ket' => $d->ket, 'ket2' => null,
                ])->concat($data->each(fn($d) => $d->asal = 'Gudang Produksi'));
            }
            if ($jenis !== 'bk') {
                array_splice($kolom, 1, 0, [['Asal', 'asal', 'teks']]);
            }
        } elseif ($jenis === 'belum_masuk') {
            $kolom = [
                ['Date', 'tgl', 'teks'], ['No Nota', 'no_nota', 'teks'], ['Lot', 'no_lot', 'teks'],
                ['Suplier', 'suplier', 'teks'], ['Status', 'status', 'teks'], ['Gram', 'gr', 'gram'],
                ['Ttl Rp', 'ttl_rp', 'total_rp'],
            ];
            $data = $this->pembelianBelumMasukBk();
        } elseif (isset(self::PEMBELIAN[$jenis])) {
            $kolom = [
                ['Date', 'tgl', 'teks'], ['No Nota', 'no_nota', 'teks'], ['Lot', 'no_lot', 'teks'],
                ['Suplier', 'suplier', 'teks'], ['Keterangan', 'ket', 'teks'], ['Gram', 'gr', 'gram'],
                ['Rp/Gr', 'rupiah', 'rp'], ['Ttl Rp', 'ttl_rp', 'total_rp'],
            ];
            $data = $this->saring($this->pembelian(), $jenis)
                ->each(fn($d) => $d->rupiah = $d->gr > 0 ? $d->ttl_rp / $d->gr : 0);
        } elseif ($jenis === 'awal') {
            $kolom = [
                ['Asal', 'asal', 'teks'], ['No Nota', 'no_nota', 'teks'], ['Tgl Nota', 'tgl_nota', 'teks'],
                ['Grade', 'grade', 'teks'], ['Gram', 'gr', 'gram'], ['Rp/Gr', 'rupiah', 'rp'], ['Ttl Rp', 'ttl_rp', 'total_rp'],
            ];
            $data = $this->rincianAwal();
        } elseif ($jenis === 'selisih') {
            $kolom = [
                ['No Nota', 'no_nota', 'teks'], ['Tgl', 'tgl', 'teks'], ['Suplier', 'suplier', 'teks'],
                ['Gram masuk', 'gr_masuk', 'angka'], ['Gram sekarang', 'gr_sekarang', 'angka'],
                ['Selisih gram', 'gr_selisih', 'gram'],
                ['Rp masuk', 'rp_masuk', 'rp'], ['Rp sekarang', 'rp_sekarang', 'rp'],
                ['Selisih Rp', 'rp_selisih', 'total_rp'],
            ];
            $data = $this->rincianSelisih();
        } elseif ($jenis === 'gaji') {
            abort_unless($this->presiden(), 403);
            $kolom = [
                ['Date', 'tgl', 'teks'], ['No Nota', 'no_nota', 'teks'], ['Keterangan', 'ket', 'teks'],
                ['Ttl Rp', 'ttl_rp', 'total_rp'],
            ];
            $data = $this->jurnalGaji()->selectRaw('tgl, no_nota, ket, debit - kredit as ttl_rp')
                ->orderBy('tgl')->orderBy('id_jurnal')->get();
        } else {
            abort(404);
        }

        if (!$this->presiden()) {
            $kolom = array_values(array_filter($kolom, fn($k) => !in_array($k[2], ['rp', 'total_rp'])));
        }

        // Urutkan dari tanggal paling muda; tanggal utama = Date, atau Tgl Nota kalau tidak ada
        $kunci = in_array('tgl', array_column($kolom, 1)) ? 'tgl' : (in_array('tgl_nota', array_column($kolom, 1)) ? 'tgl_nota' : null);
        if ($kunci) {
            $data = $data->sortBy(fn($d) => (string) ($d->{$kunci} ?? ''), SORT_STRING)->values();
        }

        return response()->json([
            'kolom' => array_map(fn($k) => ['judul' => $k[0], 'tipe' => $k[2]], $kolom),
            'data' => $data->map(fn($d) => array_map(fn($k) => $d->{$k[1]}, $kolom))->values(),
        ]);
    }

    /**
     * Per nota: yang belum di-grading, ditambah yang sudah di-grading tapi masih ada barang tanpa harga.
     * Nota in_bk = Y tidak dihitung karena langsung masuk proses tanpa lewat gudang BK.
     */
    private function pembelianBelumMasukBk(?array $periode = null)
    {
        $tanpaHarga = GudangBkModel::stokDetail('bk', false)->groupBy(fn($d) => (string) $d->no_nota);

        $hasil = DB::table('invoice_bk as a')
            ->leftJoinSub('SELECT no_nota, MAX(rupiah) as rupiah FROM buku_campur
                WHERE no_nota IS NOT NULL GROUP BY no_nota', 'b', 'b.no_nota', '=', 'a.no_nota')
            ->leftJoinSub('SELECT no_nota, SUM(qty) as qty FROM pembelian GROUP BY no_nota', 'p', 'p.no_nota', '=', 'a.no_nota')
            ->leftJoin('tb_suplier as s', 's.id_suplier', '=', 'a.id_suplier')
            ->whereRaw("COALESCE(a.in_bk, 'T') = 'T' AND COALESCE(b.rupiah, 0) = 0")
            ->orderBy('a.tgl')->orderBy('a.no_nota')
            ->selectRaw("a.tgl, a.no_nota, a.no_lot, COALESCE(s.nm_suplier, a.suplier_akhir) as suplier,
                IF(b.no_nota IS NULL, 'Belum grading', 'Belum ada harga') as status,
                IF(b.no_nota IS NULL, COALESCE(p.qty, 0), 0) as gr, COALESCE(a.total_harga, 0) as ttl_rp")
            ->get()
            ->each(function ($d) use ($tanpaHarga) {
                $d->gr += $tanpaHarga->pull($d->no_nota)?->sum('gr') ?? 0;
            });

        // Sisa barang tanpa harga yang notanya sebagian sudah ada harga
        foreach ($tanpaHarga as $nota => $barang) {
            $hasil->push((object) [
                'tgl' => $barang[0]->tgl, 'no_nota' => $nota, 'no_lot' => $barang[0]->no_lot, 'suplier' => null,
                'status' => 'Sebagian belum ada harga', 'gr' => $barang->sum('gr'), 'ttl_rp' => 0,
            ]);
        }

        return $hasil->whereBetween('tgl', $periode ?? $this->periode)->values();
    }

    /** Nota pembelian di periode yang dipilih; tercatat = 1 kalau barangnya ada di buku campur */
    private function pembelian(?array $periode = null)
    {
        return DB::table('invoice_bk as a')
            ->leftJoinSub('SELECT no_nota, SUM(qty) as qty, GROUP_CONCAT(ket SEPARATOR ", ") as ket
                FROM pembelian GROUP BY no_nota', 'p', 'p.no_nota', '=', 'a.no_nota')
            ->leftJoinSub('SELECT DISTINCT no_nota FROM buku_campur WHERE no_nota IS NOT NULL', 'b', 'b.no_nota', '=', 'a.no_nota')
            ->leftJoin('tb_suplier as s', 's.id_suplier', '=', 'a.id_suplier')
            ->whereBetween('a.tgl', $periode ?? $this->periode)
            ->orderBy('a.tgl')->orderBy('a.no_nota')
            ->selectRaw("a.tgl, a.no_nota, a.no_lot, COALESCE(s.nm_suplier, a.suplier_akhir) as suplier, p.ket,
                COALESCE(a.in_bk, 'T') as in_bk, IF(b.no_nota IS NULL, 0, 1) as tercatat,
                COALESCE(p.qty, 0) as gr, COALESCE(a.total_harga, 0) as ttl_rp")
            ->get();
    }

    private function saring($pembelian, string $jenis)
    {
        foreach (self::PEMBELIAN[$jenis] as $kolom => $nilai) {
            $pembelian = $pembelian->where($kolom, $nilai);
        }

        return $pembelian->values();
    }

    /**
     * Selisih per nota: kiri (pembelian) dikurangi kanan (barang sekarang).
     * Jumlahnya sama dengan baris Selisih, karena memakai sumber angka yang sama.
     */
    private function rincianSelisih()
    {
        $baris = [];
        $catat = function ($nota, string $sisi, $gr, $rp, $tgl = null, $suplier = null) use (&$baris) {
            $k = (string) $nota;
            $b = $baris[$k] ?? ['no_nota' => $k, 'tgl' => null, 'suplier' => null, 'gr_masuk' => 0, 'rp_masuk' => 0, 'gr_sekarang' => 0, 'rp_sekarang' => 0];
            $b["gr_$sisi"] += (float) $gr;
            $b["rp_$sisi"] += (float) $rp;
            $b['tgl'] = $b['tgl'] ?? $tgl;
            $b['suplier'] = $b['suplier'] ?? $suplier;
            $baris[$k] = $b;
        };

        $pembelian = $this->pembelian();
        foreach ($pembelian as $d) {
            $catat($d->no_nota, 'masuk', $d->gr, $d->ttl_rp, $d->tgl, $d->suplier);
        }
        foreach ($this->saring($pembelian, 'in_bk_wip') as $d) {
            $catat($d->no_nota, 'sekarang', $d->gr, $d->ttl_rp, $d->tgl, $d->suplier);
        }
        foreach ($this->pembelianBelumMasukBk() as $d) {
            $catat($d->no_nota, 'sekarang', $d->gr, $d->ttl_rp, $d->tgl, $d->suplier);
        }
        foreach (['bk', 'reject', 'proses'] as $jenis) {
            foreach (GudangBkModel::stokDetail(...[...self::STOK[$jenis], $this->periode]) as $d) {
                $catat($d->no_nota, 'sekarang', $d->gr, $d->gr * $d->rupiah, $d->tgl_nota);
            }
        }

        $hasil = [];
        foreach ($baris as $b) {
            $b['gr_selisih'] = $b['gr_masuk'] - $b['gr_sekarang'];
            $b['rp_selisih'] = $b['rp_masuk'] - $b['rp_sekarang'];
            if (abs($b['gr_selisih']) < 0.5 && abs($b['rp_selisih']) < 1) {
                continue;
            }
            $b['no_nota'] = $b['no_nota'] === '' ? '(tanpa nota 2026)' : $b['no_nota'];
            $b['tgl'] = $b['tgl'] ?? '';
            $b['suplier'] = $b['suplier'] ?? '';
            $hasil[] = (object) $b;
        }
        usort($hasil, fn($a, $b) => abs($b->gr_selisih) <=> abs($a->gr_selisih));

        return collect($hasil);
    }

    /** Isi detail Stok awal: barang gudang bk sebelum periode, sumbernya sama dengan stokAwal(). */
    private function rincianAwal()
    {
        return GudangBkModel::stokDetail(...[...self::STOK['bk'], $this->batasAwal()])
            ->map(fn($d) => (object) [
                'asal' => 'Gudang bk', 'no_nota' => $d->no_nota ?: '(tanpa nota)', 'tgl_nota' => $d->tgl_nota ?? '',
                'grade' => $d->nm_grade, 'gr' => (float) $d->gr, 'rupiah' => (float) $d->rupiah,
                'ttl_rp' => (float) $d->gr * (float) $d->rupiah,
            ])
            ->sortByDesc('gr')->values();
    }

    /**
     * Stok awal = stok gudang bk pada tanggal awal periode: barang yang masih di gudang bk
     * (belum masuk proses, reject, atau gabung Y) dan tanggalnya sebelum periode.
     * Dipakai di kiri dan kanan, jadi selisih periode tidak berubah.
     */
    private function stokAwal(): object
    {
        $t = GudangBkModel::stokTotal(...[...self::STOK['bk'], $this->batasAwal()]);

        return (object) ['gr' => (float) $t->gr, 'rp' => (float) $t->ttl_rp];
    }

    private function batasAwal(): array
    {
        return [self::AWAL, date('Y-m-d', strtotime($this->periode[0] . ' -1 day'))];
    }

    /**
     * Sisi kanan setelah tutup buku. Saldo tutup masuk Stok sekarang; baris lain mulai dari 0
     * dan hanya bertambah dari perpindahan yang dicatat sesudah tanggal tutup buku.
     */
    private function sekarangSetelahTutup(object $t, $pembelian): array
    {
        $map = ['bk' => 'bk', 'reject' => 'reject', 'produksi' => 'proses'];
        $aliran = ['bk' => [0.0, 0.0], 'reject' => [0.0, 0.0], 'proses' => [0.0, 0.0]];
        // hanya perpindahan setelah tanggal tutup buku
        foreach (DB::table('perpindahan_gudang')->where('tgl', '>', $t->tanggal)->get() as $p) {
            $gr = (float) $p->gr;
            $rp = $gr * (float) $p->rupiah;
            if (isset($map[$p->ke])) {
                $aliran[$map[$p->ke]][0] += $gr;
                $aliran[$map[$p->ke]][1] += $rp;
            }
            if (isset($map[$p->dari])) {
                $aliran[$map[$p->dari]][0] -= $gr;
                $aliran[$map[$p->dari]][1] -= $rp;
            }
        }

        // pembelian in bk sesudah tutup langsung masuk Proses
        $inBk = $this->saring($pembelian, 'in_bk_wip');
        $proses = [$aliran['proses'][0] + $inBk->sum('gr'), $aliran['proses'][1] + $inBk->sum('ttl_rp')];
        $reject = $aliran['reject'];
        $hapus = [0.0, 0.0];

        // pembelian sesudah tutup: yang sudah tercatat di buku campur masuk Stok sekarang,
        // yang belum tercatat masuk Pembelian belum grading
        $sudahGrading = $pembelian->where('in_bk', 'T')->where('tercatat', 1);
        $belumGrading = $pembelian->where('in_bk', 'T')->where('tercatat', 0);
        $belum = [$belumGrading->sum('gr'), $belumGrading->sum('ttl_rp')];

        // stok sekarang = saldo tutup + pembelian yang sudah grading - yang sudah pindah ke baris lain
        $saldo = $this->saldoTutup($t);
        $stok = [
            $saldo->gr + $sudahGrading->sum('gr') - $aliran['proses'][0] - $reject[0] - $hapus[0],
            $saldo->rp + $sudahGrading->sum('ttl_rp') - $aliran['proses'][1] - $reject[1] - $hapus[1],
        ];

        return [
            ['Stok sekarang', $stok[0], $stok[1], 'bk'],
            ['Pembelian belum grading', $belum[0], $belum[1], null],
            ['Proses', $proses[0], $proses[1], 'proses'],
            ['Reject', $reject[0], $reject[1], 'reject'],
        ];
    }

    /** Tutup buku terakhir sebelum periode: periode ini mulai dari saldo tutup tersebut */
    private function tutupTerakhir(): ?object
    {
        return DB::table('tutup_buku')->where('tanggal', '<', $this->periode[0])->orderByDesc('tanggal')->first();
    }

    private function saldoTutup(object $t): object
    {
        // stok awal = barang yang masih di gudang bk + pembelian belum masuk bk; proses, reject, dan barang hapus tidak termasuk
        return (object) [
            'gr' => (float) $t->bk_gr + (float) $t->belum_gr,
            'rp' => (float) $t->bk_rp + (float) $t->belum_rp,
        ];
    }

    private function labelAwal(?object $t): string
    {
        return 'Stok awal ' . date('d-m-Y', strtotime($t ? $t->tanggal : $this->periode[0]));
    }

    /** Simpan saldo awal manual pada tanggal tutup buku (hanya presiden). Semua saldo masuk ke gudang bk. */
    public function tutupBuku(Request $r)
    {
        if (!$this->presiden()) {
            abort(403);
        }
        $tgl = $this->tanggal($r->input('tanggal'));
        if (!$tgl) {
            return back()->with('error', 'Isi tanggal tutup buku dengan benar');
        }
        // saldo = barang bk yang ada sekarang (sama dengan Stok sekarang)
        $bk = GudangBkModel::stokTotal(...[...self::STOK['bk'], null]);
        if (DB::table('tutup_buku')->where('tanggal', $tgl)->exists()) {
            return back()->with('error', 'Tutup buku untuk tanggal itu sudah ada');
        }

        DB::table('tutup_buku')->insert([
            'tanggal' => $tgl,
            'bk_gr' => (float) $bk->gr, 'bk_rp' => (float) $bk->ttl_rp,
            'belum_gr' => 0, 'belum_rp' => 0,
            'proses_gr' => 0, 'proses_rp' => 0,
            'reject_gr' => 0, 'reject_rp' => 0,
            'hapus_gr' => 0, 'hapus_rp' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('sukses', 'Tutup buku ' . date('d-m-Y', strtotime($tgl)) . ' tersimpan');
    }
    private function jurnalGaji()    {
        return DB::table('jurnal')->where('id_akun', self::AKUN_GAJI)->whereBetween('tgl', $this->periode);
    }

    private function tanggal($teks): ?string
    {
        return is_string($teks) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $teks, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $teks : null;
    }

    private function presiden(): bool
    {
        return auth()->user()->posisi_id == 1;
    }
}
