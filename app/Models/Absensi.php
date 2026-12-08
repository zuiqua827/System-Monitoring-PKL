<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\AttendanceTimeCast;
use Database\Factories\AbsensiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $penempatan_pkl_id
 * @property Carbon $tanggal
 * @property string $status
 * @property string|null $mode_kerja
 * @property string $status_validasi
 * @property Carbon|null $jam_masuk
 * @property Carbon|null $jam_keluar
 * @property string|null $device
 * @property string|null $browser
 * @property string|null $ip_address
 * @property string|null $latitude_masuk
 * @property string|null $longitude_masuk
 * @property string|null $latitude_keluar
 * @property string|null $longitude_keluar
 * @property int|null $radius
 * @property string|null $jarak
 * @property float|null $accuracy
 * @property bool $lokasi_valid
 * @property bool $validasi_lokasi_aktif
 * @property bool $di_luar_radius
 * @property bool $gps_tidak_tersedia
 * @property bool $foto_mencurigakan
 * @property string|null $catatan_keamanan
 * @property string|null $foto_masuk
 * @property string|null $foto_pulang
 * @property string|null $lokasi_masuk
 * @property string|null $lokasi_pulang
 * @property string|null $keterangan
 * @property int|null $validated_by
 * @property Carbon|null $validated_at
 * @property string|null $catatan_validasi
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read PenempatanPKL $penempatanPKL
 * @property-read PenempatanPKL $penempatan
 */
class Absensi extends Model
{
    /** @use HasFactory<AbsensiFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'absensi';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'penempatan_pkl_id',
        'shift_id',
        'tanggal',
        'status',
        'mode_kerja',
        'status_validasi',
        'jam_masuk',
        'jam_keluar',
        'lupa_checkout',
        'device',
        'browser',
        'ip_address',
        'latitude_masuk',
        'longitude_masuk',
        'latitude_keluar',
        'longitude_keluar',
        'radius',
        'jarak',
        'accuracy',
        'lokasi_valid',
        'validasi_lokasi_aktif',
        'di_luar_radius',
        'gps_tidak_tersedia',
        'foto_mencurigakan',
        'catatan_keamanan',
        'foto_masuk',
        'foto_pulang',
        'lokasi_masuk',
        'lokasi_pulang',
        'keterangan',
        'validated_by',
        'validated_at',
        'dieskalasi_pada',
        'auto_approved',
        'catatan_validasi',
        'riwayat_penolakan',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'penempatan_pkl_id' => 'integer',
            'shift_id' => 'integer',
            'tanggal' => 'date',
            'jam_masuk' => AttendanceTimeCast::class,
            'jam_keluar' => AttendanceTimeCast::class,
            'latitude_masuk' => 'decimal:7',
            'longitude_masuk' => 'decimal:7',
            'latitude_keluar' => 'decimal:7',
            'longitude_keluar' => 'decimal:7',
            'radius' => 'integer',
            'jarak' => 'decimal:2',
            'accuracy' => 'decimal:2',
            'lokasi_valid' => 'boolean',
            'validasi_lokasi_aktif' => 'boolean',
            'di_luar_radius' => 'boolean',
            'gps_tidak_tersedia' => 'boolean',
            'foto_mencurigakan' => 'boolean',
            'validated_by' => 'integer',
            'validated_at' => 'datetime',
            'dieskalasi_pada' => 'datetime',
            'lupa_checkout' => 'boolean',
            'auto_approved' => 'boolean',
            'riwayat_penolakan' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    // ============================================================
    // RELASI PENEMPATAN PKL
    // ============================================================
    // Setiap record absensi selalu merujuk pada satu data penempatan PKL aktif.

    /**
     * Relasi ke data Penempatan PKL siswa terkait.
     * @return BelongsTo<PenempatanPKL, $this>
     */
    public function penempatanPKL(): BelongsTo
    {
        return $this->belongsTo(PenempatanPKL::class, 'penempatan_pkl_id', 'id');
    }

    /**
     * Alias relasi penempatan untuk fleksibilitas pemanggilan.
     * @return BelongsTo<PenempatanPKL, $this>
     */
    public function penempatan(): BelongsTo
    {
        return $this->belongsTo(PenempatanPKL::class, 'penempatan_pkl_id', 'id');
    }

    /**
     * Resolve the canonical status badge for list and detail views.
     *
     * @return array{label: string, badge_color: string, dot_color: string}
     */
    public function getResolvedStatusBadge(?\App\Models\Dudi $dudi = null): array
    {
        return app(\App\Services\Interfaces\AbsensiServiceInterface::class)->resolveAttendanceBadge($this, $dudi);
    }

    public function getPresensiStatusDetails(?\App\Models\Dudi $dudi = null): array
    {
        return app(\App\Services\Interfaces\AbsensiServiceInterface::class)->getPresensiStatusDetails($this, $dudi);
    }

    /**
     * Get check-in status label ('Tepat Waktu', 'Terlambat', 'Sangat Terlambat', or 'Belum Check In').
     */
    public function getCheckInStatus(?\App\Models\Dudi $dudi = null): string
    {
        return $this->getPresensiStatusDetails($dudi)['check_in']['status'];
    }

    /**
     * Get check-out status label ('Tepat Waktu', 'Pulang Sebelum Waktu', or 'Belum Check Out').
     */
    public function getCheckOutStatus(?\App\Models\Dudi $dudi = null): string
    {
        return $this->getPresensiStatusDetails($dudi)['check_out']['status'];
    }

    /** @return BelongsTo<DudiShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(DudiShift::class, 'shift_id');
    }

    /** @return BelongsTo<User, $this> */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}

