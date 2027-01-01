<?php

namespace App\Actions;

use App\Models\AcademicYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActivateAcademicYear
{
    public function __invoke(int $yearId, int $expectedId, bool $confirmedEmpty, int $actorId): void
    {
        DB::transaction(function () use ($yearId, $expectedId, $confirmedEmpty, $actorId) {
            $years = AcademicYear::orderBy('id')->lockForUpdate()->get();
            $target = $years->findOrFail($yearId);
            $current = $years->firstWhere('is_active', true);
            if ($expectedId !== ($current->id ?? 0) || $target->is_active) {
                throw ValidationException::withMessages(['current_id' => 'Semester aktif telah berubah. Muat ulang halaman dan tinjau kembali.']);
            }
            $classes = $target->classReadiness();
            if (! $confirmedEmpty && ($classes->isEmpty() || $classes->contains('students_count', 0))) {
                throw ValidationException::withMessages(['confirm_empty' => 'Konfirmasikan aktivasi saat kelas atau siswa belum lengkap.']);
            }
            if ($current) {
                $before = $current->auditState();
                $current->update(['is_active' => false]);
                $current->logChange('deactivated', $actorId, $before);
            }
            $before = $target->auditState();
            $target->update(['is_active' => true]);
            $target->logChange('activated', $actorId, $before);
        }, 3);
    }
}
