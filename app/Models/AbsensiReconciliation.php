<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $penempatan_pkl_id
 * @property int|null $absensi_id
 * @property int $dudi_id
 * @property Carbon $tanggal
 * @property int $bulan
 * @property int $tahun
 * @property string $status_verifikasi
 * @property string|null $kategori_temuan
 * @property string|null $proposed_action
 * @property array<string, mixed>|null $before_data
 * @property array<string, mixed>|null $after_data
 * @property array<string, mixed>|null $rekap_before
 * @property array<string, mixed>|null $rekap_after
 * @property string|null $alasan
 * @property string|null $catatan_guru
 * @property int|null $requested_by
 * @property Carbon|null $requested_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PenempatanPKL $penempatanPKL
 * @property-read Absensi|null $absensi
 * @property-read Dudi $dudi
 * @property-read User|null $requester
 * @property-read User|null $approver
 */
class AbsensiReconciliation extends Model
{
    protected $table = 'absensi_reconciliations';

    public const STATUS_BELUM_DIPERIKSA = 'belum_diperiksa';
    public const STATUS_PERLU_VERIFIKASI = 'perlu_verifikasi';
    public const STATUS_MENUNGGU_PERSETUJUAN = 'menunggu_persetujuan';
    public const STATUS_TERVERIFIKASI = 'terverifikasi';

    public const STATUS_LABELS = [
        self::STATUS_BELUM_DIPERIKSA => 'Belum diperiksa',
        self::STATUS_PERLU_VERIFIKASI => 'Perlu verifikasi',
        self::STATUS_MENUNGGU_PERSETUJUAN => 'Menunggu persetujuan',
        self::STATUS_TERVERIFIKASI => 'Terverifikasi',
    ];

    public const ACTION_TANDAI_LIBUR = 'tandai_libur_dikecualikan';
    public const ACTION_PERTAHANKAN_HADIR = 'pertahankan_hadir';
    public const ACTION_PERTAHANKAN_ALFA = 'pertahankan_alfa';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'penempatan_pkl_id',
        'absensi_id',
        'dudi_id',
        'tanggal',
        'bulan',
        'tahun',
        'status_verifikasi',
        'kategori_temuan',
        'proposed_action',
        'before_data',
        'after_data',
        'rekap_before',
        'rekap_after',
        'alasan',
        'catatan_guru',
        'requested_by',
        'requested_at',
        'approved_by',
        'approved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'penempatan_pkl_id' => 'integer',
            'absensi_id' => 'integer',
            'dudi_id' => 'integer',
            'tanggal' => 'date',
            'bulan' => 'integer',
            'tahun' => 'integer',
            'before_data' => 'array',
            'after_data' => 'array',
            'rekap_before' => 'array',
            'rekap_after' => 'array',
            'requested_by' => 'integer',
            'requested_at' => 'datetime',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PenempatanPKL, $this> */
    public function penempatanPKL(): BelongsTo
    {
        return $this->belongsTo(PenempatanPKL::class, 'penempatan_pkl_id');
    }

    /** @return BelongsTo<Absensi, $this> */
    public function absensi(): BelongsTo
    {
        return $this->belongsTo(Absensi::class, 'absensi_id');
    }

    /** @return BelongsTo<Dudi, $this> */
    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class, 'dudi_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
