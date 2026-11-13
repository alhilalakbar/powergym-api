<?php

namespace App\Services;

use App\Exceptions\RfidConflictException;
use App\Models\RfidCard;

class RfidMemberResolver
{
    public function resolve(string $uid): RfidCard
    {
        $cards = RfidCard::query()
            ->where('uuid_kartu', $uid)
            ->with('member')
            ->get();

        if ($cards->isEmpty()) {
            throw new RfidConflictException('Kartu RFID tidak ditemukan.', 'uid_not_found');
        }

        if ($cards->count() > 1) {
            throw new RfidConflictException('UUID RFID memiliki lebih dari satu kartu.', 'duplicate_card_uid');
        }

        $card = $cards->first();
        if ($card->status_kartu !== 'aktif') {
            throw new RfidConflictException('Kartu RFID tidak aktif.', 'card_inactive');
        }

        if ($card->member === null) {
            throw new RfidConflictException('Member terkait kartu RFID tidak ditemukan.', 'member_not_found');
        }

        if ((int) $card->id_member !== (int) $card->member->id_member) {
            throw new RfidConflictException('Relasi kartu RFID dan member tidak konsisten.', 'card_member_inconsistent');
        }

        if ($card->member->status_member !== 'aktif') {
            throw new RfidConflictException('Member tidak aktif.', 'member_inactive');
        }

        return $card;
    }
}
