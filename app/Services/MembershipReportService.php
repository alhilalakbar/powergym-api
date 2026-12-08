<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MembershipReportService
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function report(?string $start, ?string $end, array $filters = []): array
    {
        [$from, $to] = $this->bounds($start, $end);
        $members = DB::table('members');
        $memberships = DB::table('membership as m');
        if ($from) {
            $members->whereBetween('tanggal_daftar', [$from->toDateString(), $to->toDateString()]);
            $memberships->whereBetween('m.tanggal_mulai', [$from->toDateString(), $to->toDateString()]);
        }
        $allMembers = DB::table('members');
        $payments = DB::table('pembayaran_membership as p')
            ->where('p.status_pembayaran', 'berhasil')
            ->whereNotNull('p.waktu_pembayaran_berhasil')
            ->when($from, fn ($q) => $q->whereBetween('p.waktu_pembayaran_berhasil', [$from->format('Y-m-d H:i:s'), $to->endOfDay()->format('Y-m-d H:i:s')]));

        $rows = DB::table('membership as m')
            ->join('members as member', 'member.id_member', '=', 'm.id_member')
            ->join('paket_membership as package', 'package.id_paket_membership', '=', 'm.id_paket_membership')
            ->leftJoin('pembayaran_membership as p', 'p.id_membership', '=', 'm.id_membership')
            ->when(isset($filters['status']), fn ($q) => $q->where('m.status_membership', $filters['status']))
            ->when(! empty($filters['search']), fn ($q) => $q->where(fn ($s) => $s->where('member.kode_member', 'like', '%'.$filters['search'].'%')->orWhere('member.nama_member', 'like', '%'.$filters['search'].'%')))
            ->when($from, fn ($q) => $q->whereBetween('m.tanggal_mulai', [$from->toDateString(), $to->toDateString()]))
            ->select('m.id_membership', 'm.tanggal_mulai', 'm.tanggal_berakhir', 'm.status_membership', 'm.harga_paket_snapshot', 'm.durasi_paket_snapshot', 'member.kode_member', 'member.nama_member', 'package.nama_paket_membership', 'p.status_pembayaran', 'p.jumlah_pembayaran', 'p.waktu_pembayaran_berhasil')
            ->orderByDesc('m.tanggal_mulai');

        $paginator = $rows->paginate($this->perPage($filters['per_page'] ?? 20), ['*'], 'page', $filters['page'] ?? 1);
        $renewals = DB::table('membership as newer')->whereNotNull('newer.tanggal_mulai')->when($from, fn ($q) => $q->whereBetween('newer.tanggal_mulai', [$from->toDateString(), $to->toDateString()]))->whereExists(function ($q) {
            $q->select(DB::raw(1))->from('membership as older')->whereColumn('older.id_member', 'newer.id_member')->whereColumn('older.tanggal_mulai', '<', 'newer.tanggal_mulai');
        })->count();
        $distribution = DB::table('membership as m')->join('paket_membership as p', 'p.id_paket_membership', '=', 'm.id_paket_membership')->when($from, fn ($q) => $q->whereBetween('m.tanggal_mulai', [$from->toDateString(), $to->toDateString()]))->select('p.nama_paket_membership')->selectRaw('COUNT(*) as total')->groupBy('p.id_paket_membership', 'p.nama_paket_membership')->orderByDesc('total')->get();

        return [
            'period' => ['start' => $start, 'end' => $end, 'timezone' => self::TIMEZONE],
            'summary' => [
                'total_members' => $allMembers->count(),
                'active_members' => (clone $allMembers)->where('status_member', 'aktif')->count(),
                'expired_memberships' => (clone $memberships)->where('m.status_membership', 'kedaluwarsa')->count(),
                'new_members' => $members->count(),
                'renewals' => $renewals,
                'membership_revenue' => number_format((float) $payments->sum('p.jumlah_pembayaran'), 2, '.', ''),
            ],
            'distribution' => $distribution,
            'transactions' => $paginator,
        ];
    }

    private function bounds(?string $start, ?string $end): array
    {
        if (! $start || ! $end) {
            return [null, null];
        }
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $start, self::TIMEZONE)->startOfDay();
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $end, self::TIMEZONE)->startOfDay();

        return [$from, $to];
    }

    private function perPage(mixed $value): int
    {
        return in_array((int) $value, [10, 20, 50, 100], true) ? (int) $value : 20;
    }
}
