<?php

/*
 *
 * File ini bagian dari:
 *
 * OpenSID
 *
 * Sistem informasi desa sumber terbuka untuk memajukan desa
 *
 * Aplikasi dan source code ini dirilis berdasarkan lisensi GPL V3
 *
 * Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 *
 * Dengan ini diberikan izin, secara gratis, kepada siapa pun yang mendapatkan salinan
 * dari perangkat lunak ini dan file dokumentasi terkait ("Aplikasi Ini"), untuk diperlakukan
 * tanpa batasan, termasuk hak untuk menggunakan, menyalin, mengubah dan/atau mendistribusikan,
 * asal tunduk pada syarat berikut:
 *
 * Pemberitahuan hak cipta di atas dan pemberitahuan izin ini harus disertakan dalam
 * setiap salinan atau bagian penting Aplikasi Ini. Barang siapa yang menghapus atau menghilangkan
 * pemberitahuan ini melanggar ketentuan lisensi Aplikasi Ini.
 *
 * PERANGKAT LUNAK INI DISEDIAKAN "SEBAGAIMANA ADANYA", TANPA JAMINAN APA PUN, BAIK TERSURAT MAUPUN
 * TERSIRAT. PENULIS ATAU PEMEGANG HAK CIPTA SAMA SEKALI TIDAK BERTANGGUNG JAWAB ATAS KLAIM, KERUSAKAN ATAU
 * KEWAJIBAN APAPUN ATAS PENGGUNAAN ATAU LAINNYA TERKAIT APLIKASI INI.
 *
 * @package   OpenSID
 * @author    Tim Pengembang OpenDesa
 * @copyright Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * @copyright Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 *
 */

namespace App\Libraries\TinyMCE;

use App\Models\LogSurat;
use App\Models\Penduduk;

class KodeIsianGambar
{
    private $urls_id;

    public function __construct(private $request, private $result, private $surat = null, private $lampiran = false)
    {
    }

    public static function set($request, $result, $surat = null, $lampiran = false): array
    {
        $result = str_replace(['alt="[logo]"', 'alt="[logo_bsre]"', 'alt="[foto_penduduk]"'], 'alt=""', $result);

        return (new self($request, $result, $surat, $lampiran))->setKodeIsianGambar();
    }

    public function setKodeIsianGambar(): array
    {
        // Logo Surat
        $file_logo = $this->request['logo_garuda'] ? FCPATH . LOGO_GARUDA : gambar_desa(identitas()->logo, false, true);
        $this->replacePlaceholder('[logo]', $file_logo, 90, 90);

        // Logo BSrE
        if (setting('tte') == 1) {
            $this->replacePlaceholder('[logo_bsre]', FCPATH . LOGO_BSRE, height: 50 );
        }

        // Foto Penduduk
        $fotoPath = FCPATH . LOKASI_USER_PICT . Penduduk::find($this->surat['id_pend'])->foto;
        $this->replacePlaceholder('[foto_penduduk]', $fotoPath, 90, 'auto');

        // QR_Code Surat
        $this->handleQrCode();

        return [
            'result'  => $this->result,
            'urls_id' => $this->urls_id ?? null,
        ];
    }

    /**
     * Mengganti placeholder dengan tag gambar berformat base64 jika file tersedia.
     */
    private function replacePlaceholder(string $placeholder, string $filePath, int $width = 90, mixed $height = 90): void
    {
        $realPath = realpath($filePath);
        $imgTag   = ''; // Placeholder dihapus jika gambar tidak tersedia
        if ($realPath && file_exists($realPath)) {
            $base64   = base64_encode(file_get_contents($realPath));
            $mimeType = mime_content_type($realPath);
            $imgSrc   = "data:{$mimeType};base64,{$base64}";
            $imgTag   = "<img src=\"{$imgSrc}\" width=\"{$width}\" height=\"{$height}\" />";
        }

        $this->result = str_replace($placeholder, $imgTag, $this->result);
    }

    /**
     * Menangani logika kode QR, memastikan kompatibilitas dengan Html2Pdf.
     */
    private function handleQrCode(): void
    {
        $hasPlaceholder = str_contains($this->result, '[qr_code]');
        $hasQrImage     = preg_match('/<img[^>]+alt="qrcode-surat"[^>]*>/i', (string) $this->result);

        // Jika tidak ada tag [qr_code] maupun gambar qrcode-surat dalam result, langsung return
        if (! $hasPlaceholder && ! $hasQrImage) {
            return;
        }

        // Default: jika qr_code tidak diset, anggap true (null coalescing)
        $qr_code_enabled = $this->request['qr_code'] ?? true;

        // Jika explicitly disabled, hapus tag/gambar
        if (! $qr_code_enabled) {
            $this->result = str_replace('[qr_code]', '', $this->result);
            $this->result = preg_replace('/<img[^>]+alt="qrcode-surat"[^>]*>/i', '', (string) $this->result);

            return;
        }

        // Generate kode QR (dari surat atau dummy)
        $cek = $this->surat ? LogSurat::buatQrCode($this->surat->nama_surat, identitas('logo')) : dummyQrCode(identitas('logo'));

        // Pastikan gambar kode QR valid sebelum diproses
        $qrcodePath = $cek['viewqr'] ?? null;

        if (! $qrcodePath || ! file_exists($qrcodePath)) {
            $this->urls_id = $cek['urls_id'] ?? null;

            return;
        }

        // Generate base64 image
        $base64   = base64_encode(file_get_contents($qrcodePath));
        $mimeType = mime_content_type($qrcodePath);
        $qrcode   = "<img src=\"data:{$mimeType};base64,{$base64}\" width=\"90\" height=\"90\" alt=\"qrcode-surat\" />";

        if ($this->surat) {
            if ($this->shouldIncludeQrCode()) {
                if ($hasPlaceholder) {
                    $this->result = str_replace('[qr_code]', $qrcode, $this->result);
                }
                if ($hasQrImage) {
                    $this->result = preg_replace('/<img[^>]+alt="qrcode-surat"[^>]*>/i', $qrcode, (string) $this->result);
                }
            }
        } else {
            // Saat pratinjau ($this->surat == null), ganti [qr_code] dengan QR dummy
            $this->result = str_replace('[qr_code]', $qrcode, $this->result);
        }

        $this->urls_id = $cek['urls_id'] ?? null;
    }

    /**
     * Menentukan apakah kode QR harus dimasukkan dalam hasil.
     */
    private function shouldIncludeQrCode(): bool
    {
        return (setting('tte') == 1 && ($this->surat->verifikasi_kades == LogSurat::TERIMA || $this->lampiran)) || setting('tte') == 0;
    }
}
