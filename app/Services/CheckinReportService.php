<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CheckinReportService
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function report(array $filters): array
    {
        $base = $this->filteredQuery($filters);
        $page = $this->detailQuery($filters)->paginate(
            $this->perPage($filters['per_page'] ?? 20),
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );
        $hours = $this->filteredQuery($filters)
            ->selectRaw('HOUR(c.tanggal_checkin) as hour, COUNT(*) as total')
            ->groupByRaw('HOUR(c.tanggal_checkin)')
            ->orderByDesc('total')
            ->get();
        $members = $this->filteredQuery($filters)
            ->join('members as m', 'm.id_member', '=', 'c.id_member')
            ->select('m.id_member', 'm.kode_member', 'm.nama_member')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('m.id_member', 'm.kode_member', 'm.nama_member')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
        $daily = $this->filteredQuery($filters)
            ->selectRaw('DATE(c.tanggal_checkin) as period, COUNT(*) as total')
            ->groupByRaw('DATE(c.tanggal_checkin)')
            ->orderBy('period')
            ->get();
        return ['period' => ['start' => $filters['start'] ?? null, 'end' => $filters['end'] ?? null, 'timezone' => self::TIMEZONE], 'summary' => ['total_checkins' => $base->count(), 'unique_members' => $this->filteredQuery($filters)->distinct()->count('c.id_member')], 'daily' => $daily, 'busy_hours' => $hours, 'top_members' => $members, 'data' => $page];
    }

    private function filteredQuery(array $filters)
    {
        return DB::table('members_checkins as c')
            ->when(isset($filters['id_member']), fn ($q) => $q->where('c.id_member', $filters['id_member']))
            ->when(isset($filters['id_pengguna']), fn ($q) => $q->where('c.id_pengguna', $filters['id_pengguna']))
            ->when(isset($filters['id_rfid_cards']), fn ($q) => $q->where('c.id_rfid_cards', $filters['id_rfid_cards']))
            ->when(isset($filters['start']), fn ($q) => $q->whereBetween('c.tanggal_checkin', [$filters['start'].' 00:00:00', $filters['end'].' 23:59:59']));
    }

    private function detailQuery(array $filters)
    {
        return $this->filteredQuery($filters)
            ->join('members as m', 'm.id_member', '=', 'c.id_member')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'c.id_pengguna')
            ->join('rfid_cards as r', 'r.id_rfid_cards', '=', 'c.id_rfid_cards')
            ->select('c.id_member_checkins', 'c.kode_member_checkins', 'c.tanggal_checkin', 'm.id_member', 'm.kode_member', 'm.nama_member', 'u.id_pengguna', 'u.nama_lengkap', 'r.id_rfid_cards', 'r.uuid_kartu')
            ->orderByDesc('c.tanggal_checkin')
            ->orderByDesc('c.id_member_checkins');
    }

    private function perPage(mixed $value): int
    {
        return in_array((int) $value, [10, 20, 50, 100], true) ? (int) $value : 20;
    }
}
