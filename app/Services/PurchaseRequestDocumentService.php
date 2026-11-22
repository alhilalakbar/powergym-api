<?php

namespace App\Services;

use App\Exceptions\PaymentConflictException;
use App\Models\PermintaanPembelian;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Carbon\CarbonInterface;

class PurchaseRequestDocumentService
{
    public function requestPdf(PermintaanPembelian $request): PDF
    {
        return PdfFacade::loadView('documents.purchase-request', $this->requestData($request))
            ->setPaper('a4', 'portrait');
    }

    public function approvalPdf(PermintaanPembelian $request): PDF
    {
        return PdfFacade::loadView('documents.purchase-approval', $this->approvalData($request))
            ->setPaper('a4', 'portrait');
    }

    /** @return array<string, mixed> */
    public function requestData(PermintaanPembelian $request): array
    {
        $request = $this->loadRequest($request);

        return [
            'request' => $request,
            'code' => $request->kode_permintaan,
            'submittedAt' => $this->date($request->tanggal_permintaan),
            'applicant' => $request->pengaju?->nama_lengkap ?? '—',
            'statusLabel' => $this->requestStatusLabel($request->status_permintaan),
            'reason' => $request->alasan,
            'note' => $request->catatan,
            'details' => $request->details,
        ];
    }

    /** @return array<string, mixed> */
    public function approvalData(PermintaanPembelian $request): array
    {
        $request = $this->loadRequest($request);

        if ($request->status_permintaan === 'pending') {
            throw new PaymentConflictException(
                'Dokumen persetujuan belum dapat dibuat karena permintaan belum diputuskan Owner.'
            );
        }

        if ($request->penyetuju === null || $request->tanggal_persetujuan === null) {
            throw new PaymentConflictException(
                'Dokumen persetujuan tidak dapat dibuat karena data keputusan Owner belum lengkap.'
            );
        }

        return [
            'request' => $request,
            'code' => $request->kode_permintaan,
            'submittedAt' => $this->date($request->tanggal_permintaan),
            'decidedAt' => $this->date($request->tanggal_persetujuan, true),
            'applicant' => $request->pengaju?->nama_lengkap ?? '—',
            'approver' => $request->penyetuju->nama_lengkap,
            'approvalStatus' => $this->approvalStatusLabel($request),
            'requestNote' => $request->catatan,
            'approvalNote' => $request->catatan_persetujuan,
            'details' => $request->details->map(function ($detail): array {
                $requested = (int) $detail->jumlah_diminta;
                $approved = (int) ($detail->jumlah_disetujui ?? 0);

                return [
                    'detail' => $detail,
                    'requested' => $requested,
                    'approved' => $approved,
                    'decisionLabel' => $this->detailDecisionLabel($requested, $approved),
                ];
            })->all(),
        ];
    }

    public function requestStatusLabel(string $status): string
    {
        return match ($status) {
            'disetujui' => 'Disetujui',
            'ditolak' => 'Ditolak',
            default => 'Menunggu Keputusan Owner',
        };
    }

    public function approvalStatusLabel(PermintaanPembelian $request): string
    {
        $details = $request->details;
        $hasApproved = $details->contains(
            fn($detail): bool => (int) ($detail->jumlah_disetujui ?? 0) > 0
        );
        $fullyApproved = $details->every(
            fn($detail): bool => (int) ($detail->jumlah_disetujui ?? 0) === (int) $detail->jumlah_diminta
        );

        return ! $hasApproved
            ? 'Ditolak'
            : ($fullyApproved ? 'Disetujui' : 'Disetujui Sebagian');
    }

    public function detailDecisionLabel(int $requested, int $approved): string
    {
        return $approved === 0
            ? 'Ditolak'
            : ($approved === $requested ? 'Disetujui' : 'Disetujui Sebagian');
    }

    private function loadRequest(PermintaanPembelian $request): PermintaanPembelian
    {
        return $request->fresh()->load([
            'details.produk',
            'pengaju',
            'penyetuju',
        ]);
    }


    private function date(?CarbonInterface $date, bool $withTime = false): string
    {
        if ($date === null) {
            return '—';
        }

        $date = $date->copy()->timezone('Asia/Jakarta');

        return $withTime
            ? $date->translatedFormat('d F Y, H.i') . ' WIB'
            : $date->translatedFormat('d F Y');
    }
}
