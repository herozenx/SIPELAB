<?php

namespace App\Support;

/** Isi panduan pengguna jasa. Satu sumber untuk halaman /panduan dan PDF-nya; ubah di sini untuk memperbarui keduanya. */
final class Panduan
{
    public const EDISI = 'November 2026';

    /**
     * Setiap bab: id, judul, ikon, pengantar, langkah (boleh <b>), catatan [jenis, teks], khusus (blok tambahan).
     * Gambar layar tiap bab, di halaman web dan PDF: public/img/panduan/{id}.jpg (boleh tidak ada).
     */
    public static function bab(): array
    {
        return [
            ['mengenal', 'Mengenal SILANTRO', 'beranda',
              'Gunakan satu akun untuk mengajukan uji, membayar, memantau status, dan menerima LHP.',
              [
                'Pilih <b>Daftar</b> atau <b>Masuk</b> di halaman depan.',
                'Setelah masuk, gunakan <b>Beranda</b> untuk melihat tindakan yang perlu dilakukan.',
                'Gunakan <b>Permohonan saya</b> untuk membuka status dan dokumen.',
              ],
              [['info', 'Di HP, semua menu tersedia setelah menekan <b>Menu</b>.']], null],
            ['akun', 'Akun dan Jenis Layanan', 'akun',
              'Buat akun lalu pilih jenis layanan yang diinginkan',
              [
                'Isi nama penanggung jawab, nama usaha/instansi, alamat, email, telepon, dan kata sandi. Akun ini menjadi <b>admin perusahaan</b> yang bisa menambah akun operator. Operator dari PT lain? Isi <b>Nama PT operator</b>; PT itu bisa dipilih saat mengajukan.',
                'Saat mengajukan, pilih tujuan permohonan: <b>Ekspor (Test Result)</b>, <b>Uji Mandiri</b>, <b>Uji Banding</b>, <b>Surveilen</b>, <b>Monitoring</b>, <b>Uji Ulang</b>, atau <b>Pengujian Eksternal</b>. Ekspor dan Uji Mandiri dibayar sebelum pengujian; Surveilen, Uji Ulang, dan Pengujian Eksternal dibayar setelah LHP terbit; Uji Banding dan Monitoring tanpa biaya.',
                'Uji Profisiensi ditetapkan petugas Balai, tanpa biaya. Petugas dapat menyesuaikan tujuan permohonan saat registrasi.',
              ],
              [['info', 'Nama usaha/instansi dicetak sebagai pemohon pada dokumen resmi.']], null],
            ['ajukan', 'Ajukan dan serahkan sampel', 'tambah',
              'Isi permohonan, lalu bawa sampel fisik ke loket Balai.',
              [
                'Klik <b>Ajukan uji</b>, pilih tujuan permohonan, lalu isi tiap produk: komoditas, nama sampel, jumlah, dan berat. Menguji beberapa produk sekaligus? Klik <b>Tambah produk</b>.',
                'Pilih parameter uji dan jumlah pengujiannya, centang persetujuan metode, biaya, dan waktu, bubuhkan tanda tangan di kotak yang tersedia, lalu lampirkan dokumen pendukung bila ada.',
                'Setelah dikirim, Anda mendapat kode sampel (mis. SP.E/251126.01). Bawa sampel ke loket dan sebutkan kode itu.',
                'Petugas memverifikasi, meregistrasi sampel, dan menerbitkan kode sampel atau billing bila diperlukan.',
              ],
              [['info', 'Dokumen pendukung boleh berupa PDF, JPG, atau PNG, maksimal 5 MB per berkas.']], null],
            ['bayar', 'Bayar dan unggah bukti', 'berkas',
              'Bayar melalui SIMPONI sesuai jenis layanan, lalu unggah bukti penyetoran.',
              [
                'Buka permohonan yang berstatus <b>Menunggu Pembayaran</b>.',
                'Catat kode billing dan jumlah setor, lalu bayar melalui bank, ATM, mobile banking, atau kantor pos.',
                'Unggah bukti setor dan kirimkan sebagai bukti pembayaran. Nomor NTPN tidak perlu diketik.',
                'Tunggu petugas Bendahara mengonfirmasi penerimaan dana.',
              ],
              [['info', 'Jika bukti ditolak, alasan ditampilkan pada permohonan dan bukti dapat diunggah ulang.']], null],
            ['pantau', 'Pantau status dan terima LHP', 'jam',
              'Status terbaru ditampilkan di halaman permohonan.',
              [
                'Periksa status: verifikasi, pembayaran, pengujian, penyusunan LHP, atau LHP selesai.',
                'Gunakan <b>Perkiraan Selesai</b> sebagai target waktu dalam hari kerja.',
                'Setelah LHP selesai, status permohonan berubah menjadi selesai. LHP dicetak dan diserahkan oleh petugas di kantor Balai.',
                'Untuk memeriksa keaslian, pindai QR Code atau masukkan 12 karakter kode verifikasi.',
              ],
              [['info', 'Hari kerja adalah Senin sampai Jumat, di luar hari libur.']], 'norma'],
            ['bantuan', 'Bantuan dan pertanyaan', 'chat',
              'Gunakan pertanyaan yang paling sesuai, atau hubungi petugas.',
              [],
              [], 'faq'],
        ];
    }

    /** [pertanyaan, jawaban] */
    public static function faq(): array
    {
        return [
            ['Berapa lama sampai LHP selesai?', "Target pemeriksaan ditampilkan di permohonan. Lama uji mengikuti parameter terpanjang yang Anda pilih, dihitung sejak tanggal pengujian (lihat tabel norma waktu)."],
            ['Mengapa hasil uji belum tampil?', 'Hasil uji ditampilkan setelah pengujian dan penyusunan LHP disahkan.'],
            ['Jenis berkas yang bisa diunggah?', 'PDF, JPG, atau PNG, maksimal 5 MB untuk setiap berkas.'],
            ['Lupa kata sandi?', 'Hubungi petugas Balai untuk mereset kata sandi, lalu gantikan kata sandi saat masuk kembali.'],
        ];
    }

    /** [istilah, arti] */
    public static function istilah(): array
    {
        return [
            ['SIMPONI', 'Sistem Informasi PNBP Online milik Kementerian Keuangan untuk menyetor tagihan layanan.'],
            ['Kode billing', '15 digit kode tagihan SIMPONI yang dipakai saat membayar.'],
            ['Kode sampel', 'Kode registrasi dari buku sampel, mis. SP.M/221126.01 (jenis layanan / tanggal diterima . nomor urut harian; akhiran A, B, C untuk tiap produk bila lebih dari satu).'],
            ['LHP', 'Laporan Hasil Pengujian, dokumen resmi hasil pengujian sampel.'],
        ];
    }
}
