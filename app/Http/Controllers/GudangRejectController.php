<?php

namespace App\Http\Controllers;

use App\Models\GudangBkModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class GudangRejectController extends Controller
{
    private const SHEET = 'Reject';

    // judul kolom excel => [kolom database, tipe, panjang maksimal]
    private const KOLOM = [
        'Buku' => ['buku', 'teks', 100],
        'Date' => ['tgl', 'tanggal', null],
        'Grade' => ['nm_grade', 'teks', 100],
        'Pcs' => ['pcs', 'angka', null],
        'Gram' => ['gr', 'angka', null],
        'Rp/Gr' => ['rupiah', 'angka', null],
        'Lot' => ['no_lot', 'angka', null],
        'Keterangan/Nama Partai Herry' => ['ket', 'teks', 100],
        'Keterangan/Nama Partai Sinta' => ['ket2', 'teks', 225],
        'Lok' => ['lok_tgl', 'teks', 100],
    ];

    public function index()
    {
        $total = GudangBkModel::totalGudangBk('reject', true);

        return view('gudang_bk.index', [
            'title' => 'Gudang Reject',
            'totalPcs' => $total->pcs ?? 0,
            'totalGr' => $total->gr ?? 0,
            'totalRp' => $total->ttl_rp ?? 0,
            'presiden' => $this->presiden(),
            'nm_gudang' => 'reject',
            'gudang_sendiri' => true,
        ]);
    }

    public function export()
    {
        $kolom = $this->kolom();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET);
        $sheet->fromArray(array_merge(['ID'], array_keys($kolom)));
        $akhir = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$akhir}1")->getFont()->setBold(true);
        $sheet->setCellValue([count($kolom) + 3, 1], 'kl mau import barang baru id kosongkan');

        $baris = 2;
        foreach (GudangBkModel::semuaGudangBk('reject', !$this->dariTab()) as $d) {
            $sheet->setCellValue([1, $baris], $d->id_buku_campur);
            $no = 2;
            foreach ($kolom as [$field, $tipe]) {
                $nilai = $d->$field;
                if ($nilai !== null) {
                    // Teks ditulis eksplisit supaya isi berawalan "=" tidak dianggap rumus
                    $sheet->setCellValueExplicit(
                        [$no, $baris],
                        $nilai,
                        $tipe === 'angka' ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING
                    );
                }
                $no++;
            }
            $baris++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
        }, 'Gudang Reject.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $r)
    {
        $file = $r->file('file');
        if (!$file || !$file->isValid() || strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            return $this->gagal('File harus berupa Excel (.xlsx)');
        }

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly(self::SHEET);
            $sheet = $reader->load($file->getPathname())->getSheetByName(self::SHEET);
            $data = $sheet ? $sheet->toArray(null, true, false, false) : null;
        } catch (\Throwable $e) {
            report($e);
            return $this->gagal('File Excel tidak bisa dibaca');
        }
        if ($data === null) {
            return $this->gagal('Sheet "' . self::SHEET . '" tidak ditemukan');
        }

        $judul = array_map(fn($j) => trim((string) $j), array_shift($data) ?? []);
        $posisi = [];
        foreach (array_merge(['ID'], array_keys($this->kolom())) as $nama) {
            $posisi[$nama] = array_search($nama, $judul, true);
            if ($posisi[$nama] === false) {
                return $this->gagal("Kolom \"$nama\" tidak ditemukan, gunakan file dari tombol Export");
            }
        }

        try {
            [$baru, $ubah] = DB::transaction(fn() => $this->simpan($data, $posisi));
        } catch (\DomainException $e) {
            return $this->gagal($e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return $this->gagal('Import gagal, tidak ada data yang berubah');
        }

        return $this->kembali()
            ->with('sukses', "Import berhasil: $baru barang baru, $ubah barang diubah");
    }

    private function simpan(array $data, array $posisi): array
    {
        // Hanya barang yang saat ini ada di gudang reject yang boleh diubah
        $reject = GudangBkModel::semuaGudangBk('reject', !$this->dariTab(), true)->keyBy('id_buku_campur');
        $error = [];
        $tambah = [];
        $ubah = [];
        $sudah = [];

        foreach ($data as $i => $baris) {
            $isi = array_map(fn($p) => $baris[$p] ?? null, $posisi);
            if (!array_filter($isi, fn($v) => trim((string) $v) !== '')) {
                continue;
            }
            $no = $i + 2;
            $id = trim((string) $isi['ID']);
            $lama = null;
            if ($id !== '') {
                $lama = ctype_digit($id) ? $reject->get((int) $id) : null;
                if (!$lama) {
                    $error[] = "Baris $no: ID $id bukan barang gudang reject";
                    continue;
                }
                if (isset($sudah[(int) $id])) {
                    $error[] = "Baris $no: ID $id dobel";
                    continue;
                }
                $sudah[(int) $id] = true;
            }

            $nilai = [];
            foreach ($this->kolom() as $nama => [$field, $tipe, $maks]) {
                try {
                    $nilai[$field] = $this->baca($isi[$nama], $tipe, $maks, $lama ? $lama->$field : null);
                } catch (\DomainException $e) {
                    $error[] = "Baris $no: $nama " . $e->getMessage();
                }
            }

            if (!$lama) {
                foreach (['Date' => 'tgl', 'Grade' => 'nm_grade', 'Gram' => 'gr'] as $nama => $field) {
                    if (array_key_exists($field, $nilai) && trim((string) $nilai[$field]) === '') {
                        $error[] = "Baris $no: $nama wajib diisi untuk barang baru";
                    }
                }
                $tambah[] = $nilai;
            } else {
                // Lot barang yang berasal dari nota mengikuti notanya
                if (!empty($lama->no_nota)) {
                    unset($nilai['no_lot']);
                }
                $beda = array_filter($nilai, fn($v, $f) => $v !== $lama->$f, ARRAY_FILTER_USE_BOTH);
                if ($beda) {
                    $ubah[(int) $id] = $beda;
                }
            }
        }

        if ($error) {
            $sisa = count($error) - 5;
            throw new \DomainException('Import dibatalkan. ' . implode('; ', array_slice($error, 0, 5))
                . ($sisa > 0 ? "; dan $sisa kesalahan lain" : ''));
        }

        foreach ($tambah as $nilai) {
            $nilai['pcs'] ??= 0;
            $nilai['rupiah'] ??= 0;
            $id = DB::table('buku_campur')->insertGetId([
                'id_grade' => 1,
                'gudang' => 'reject',
                'approve' => 'Y',
                'gabung' => 'T',
            ] + array_diff_key($nilai, array_flip(['buku', 'tgl', 'nm_grade'])));
            $this->simpanApprove($id, $nilai);
        }

        foreach ($ubah as $id => $beda) {
            $lama = $reject->get($id);
            $induk = ['approve' => 'Y', 'gudang' => 'reject'];
            if (array_key_exists('no_lot', $beda)) {
                $induk['no_lot'] = $beda['no_lot'];
            }
            DB::table('buku_campur')->where('id_buku_campur', $id)->update($induk);

            if ($lama->approve === 'Y' && $lama->id_approve) {
                DB::table('buku_campur_approve')->where('id_buku_campur', $id)
                    ->update($beda + ['gudang' => 'reject']);
            } else {
                $semua = [];
                foreach (self::KOLOM as [$field]) {
                    $semua[$field] = array_key_exists($field, $beda) ? $beda[$field] : $lama->$field;
                }
                $this->simpanApprove($id, $semua);
            }
        }

        return [count($tambah), count($ubah)];
    }

    private function simpanApprove(int $id, array $nilai): void
    {
        $nilai['ket2'] ??= ' ';
        DB::table('buku_campur_approve')->updateOrInsert(
            ['id_buku_campur' => $id],
            $nilai + ['gudang' => 'reject']
        );
    }

    /** Sel kosong atau tidak berubah mengembalikan nilai lama apa adanya (kecuali teks, boleh dikosongkan). */
    private function baca($sel, string $tipe, ?int $maks, $lama)
    {
        $teks = trim((string) $sel);

        if ($tipe === 'teks') {
            if ($teks === trim((string) $lama)) {
                return $lama ?? ' ';
            }
            if (mb_strlen($teks) > $maks) {
                throw new \DomainException("maksimal $maks huruf");
            }
            return $teks === '' ? ' ' : $teks;
        }

        if ($teks === '' || $teks === (string) $lama) {
            return $lama;
        }

        if ($tipe === 'tanggal') {
            if (is_int($sel) || is_float($sel)) {
                $tgl = $sel >= 1 && $sel < 2958466 ? Date::excelToDateTimeObject($sel)->format('Y-m-d') : '';
            } else {
                $tgl = $teks;
            }
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tgl, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new \DomainException('bukan tanggal yang benar (contoh 2026-12-31)');
            }
            return $tgl;
        }

        // Angka berupa teks seperti "1.500" ditolak karena artinya rancu
        if (!is_int($sel) && !is_float($sel) && !ctype_digit($teks)) {
            throw new \DomainException('harus berupa angka');
        }
        $angka = (float) $sel;
        if ($lama !== null && (string) $angka === (string) (float) $lama) {
            return $lama;
        }
        if ($angka < 0) {
            throw new \DomainException('tidak boleh minus');
        }
        return $angka;
    }

    /** Harga hanya untuk presiden, sama seperti di tampilan tabel. */
    private function kolom(): array
    {
        return $this->presiden() ? self::KOLOM : array_diff_key(self::KOLOM, ['Rp/Gr' => true]);
    }

    /** Tab Reject di gudangBk hanya memuat barang bergudang reject, tanpa yang gudangnya kosong. */
    private function dariTab(): bool
    {
        return request()->boolean('dari_tab');
    }

    private function kembali()
    {
        return $this->dariTab()
            ? redirect()->route('gudangBk.index', ['nm_gudang' => 'reject'])
            : redirect()->route('gudangReject.index');
    }

    private function presiden(): bool
    {
        return auth()->user()->posisi_id == 1;
    }

    private function gagal(string $pesan)
    {
        return $this->kembali()->with('error', $pesan);
    }
}
