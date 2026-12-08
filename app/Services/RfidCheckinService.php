<?php

namespace App\Services;

use App\Exceptions\RfidConflictException;
use App\Models\Member;
use App\Models\MemberCheckin;
use App\Models\Membership;
use App\Models\RfidCard;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class RfidCheckinService
{
    /**
     * Resolve the current read-only check-in state for a UID.
     *
     * This method performs no writes. The check-in mutation still repeats the
     * same resolution inside its transaction before inserting a record.
     *
     * @return array{card: RfidCard, member: Member, membership: Membership, last_checkin: ?MemberCheckin}
     */
    public function preview(string $uid): array
    {
        return $this->resolveEligibility($uid);
    }

    public function registerCard(Member $member, string $uid): array
    {
        try {
            return DB::transaction(function () use ($member, $uid): array {
                $member = Member::whereKey($member->getKey())->lockForUpdate()->firstOrFail();
                $activeCards = RfidCard::where('id_member', $member->id_member)
                    ->where('status_kartu', 'aktif')->lockForUpdate()->get();

                if ($activeCards->count() > 1) {
                    throw new RfidConflictException('Data kartu RFID anggota tidak konsisten: terdapat lebih dari satu kartu aktif.');
                }
                if (RfidCard::where('uuid_kartu', $uid)->lockForUpdate()->exists()) {
                    throw new RfidConflictException('UID RFID sudah digunakan.');
                }

                $now = CarbonImmutable::now('Asia/Jakarta');
                $operation = $activeCards->isEmpty() ? 'registration' : 'replacement';
                if ($operation === 'replacement') {
                    $activeCards->first()->update([
                        'status_kartu' => 'nonaktif',
                        'tanggal_dinonaktifkan' => $now,
                        'alasan_nonaktif' => 'Kartu diganti',
                    ]);
                }
                $card = RfidCard::create([
                    'id_member' => $member->id_member,
                    'uuid_kartu' => $uid,
                    'tanggal_terbit' => $now,
                    'status_kartu' => 'aktif',
                ]);

                return [$operation, $card->fresh()->load('member')];
            }, 3);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new RfidConflictException('UID RFID sudah digunakan.', null, $exception);
            }
            throw $exception;
        }
    }

    public function checkin(string $uid, int $userId): MemberCheckin
    {
        return DB::transaction(function () use ($uid, $userId): MemberCheckin {
            $card = RfidCard::where('uuid_kartu', $uid)->first();
            if ($card === null) {
                throw new RfidConflictException('UID RFID tidak ditemukan.');
            }

            $member = Member::query()->useWritePdo()->whereKey($card->id_member)->lockForUpdate()->firstOrFail();
            $card = RfidCard::whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $eligibility = $this->resolveEligibility($uid, $member, $card, true);
            $now = CarbonImmutable::now('Asia/Jakarta');

            $checkin = MemberCheckin::create([
                'id_pengguna' => $userId,
                'id_member' => $eligibility['member']->id_member,
                'id_rfid_cards' => $eligibility['card']->id_rfid_cards,
                'kode_member_checkins' => $this->nextCode($now),
                'tanggal_checkin' => $now,
            ]);

            return $checkin->fresh()->load(['member', 'rfidCard', 'pengguna']);
        }, 3);
    }

    /**
     * @return array{card: RfidCard, member: Member, membership: Membership, last_checkin: ?MemberCheckin}
     */
    private function resolveEligibility(string $uid, ?Member $lockedMember = null, ?RfidCard $lockedCard = null, bool $lockLastCheckin = false): array
    {
        $card = $lockedCard ?? RfidCard::where('uuid_kartu', $uid)->first();
        if ($card === null) {
            throw new RfidConflictException('UID RFID tidak ditemukan.', 'uid_not_found');
        }

        $member = $lockedMember ?? Member::query()->whereKey($card->id_member)->firstOrFail();
        if ((int) $card->id_member !== (int) $member->id_member) {
            throw new RfidConflictException('Relasi kartu RFID dan member tidak konsisten.', 'card_member_inconsistent');
        }
        if ($card->status_kartu !== 'aktif') {
            throw new RfidConflictException('Kartu RFID tidak aktif.', 'card_inactive');
        }
        if ($member->status_member !== 'aktif') {
            throw new RfidConflictException('Member tidak aktif.', 'member_inactive');
        }

        $now = CarbonImmutable::now('Asia/Jakarta');
        $membership = $member->memberships()
            ->where('status_membership', 'aktif')
            ->whereDate('tanggal_mulai', '<=', $now->toDateString())
            ->whereDate('tanggal_berakhir', '>=', $now->toDateString())
            ->whereHas('pembayaran', fn ($query) => $query->where('status_pembayaran', 'berhasil'))
            ->orderByDesc('tanggal_berakhir')->orderByDesc('id_membership')->first();
        if ($membership === null) {
            throw new RfidConflictException('Member tidak memiliki membership aktif yang berlaku.', 'membership_ineligible');
        }

        $last = MemberCheckin::where('id_member', $member->id_member)
            ->latest('tanggal_checkin')->latest('id_member_checkins')
            ->when($lockLastCheckin, fn ($query) => $query->lockForUpdate())
            ->first();
        $lastTime = $last ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $last->getRawOriginal('tanggal_checkin'), 'Asia/Jakarta') : null;
        if ($lastTime !== null && $lastTime->addMinutes(10)->greaterThan($now)) {
            throw new RfidConflictException('Check-in member masih dalam interval 10 menit.', 'checkin_cooldown');
        }

        return [
            'card' => $card,
            'member' => $member,
            'membership' => $membership,
            'last_checkin' => $last,
        ];
    }

    private function nextCode(CarbonImmutable $now): string
    {
        $date = $now->toDateString();
        DB::table('counter_kode')->insertOrIgnore(['jenis_kode' => 'CHK', 'tanggal_kode' => $date, 'nilai_terakhir' => 0]);
        $counter = DB::table('counter_kode')->where('jenis_kode', 'CHK')->where('tanggal_kode', $date)->lockForUpdate()->firstOrFail();
        $existingMaximum = DB::table('members_checkins')
            ->where('kode_member_checkins', 'like', 'CHK-'.$now->format('Ymd').'-%')
            ->selectRaw('MAX(CAST(SUBSTRING_INDEX(kode_member_checkins, \'-\', -1) AS UNSIGNED)) AS maximum')
            ->value('maximum');
        $lastValue = max((int) $counter->nilai_terakhir, (int) $existingMaximum);
        $next = $lastValue + 1;
        DB::table('counter_kode')->where('id_counter_kode', $counter->id_counter_kode)->update(['nilai_terakhir' => $next]);

        return 'CHK-'.$now->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
