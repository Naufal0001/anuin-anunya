<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use App\SchoolAccess;
use App\SecurityAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SchoolClassController extends Controller
{
    /** @return Builder<User> */
    private function teachers(): Builder
    {
        return User::where('is_active', true)->where('officer_type', 'homeroom_teacher')
            ->whereHas('role', fn ($q) => $q->where('code', 'guru_petugas'));
    }

    public function index(Request $request): Response
    {
        $years = AcademicYear::orderByDesc('start_date')->get(['id', 'name', 'semester', 'start_date', 'end_date', 'is_active']);
        $year = $years->find($request->integer('year')) ?? $years->firstWhere('is_active', true) ?? $years->first();
        $today = now('Asia/Jakarta')->toDateString();
        $date = null;
        $classes = [];
        if ($year) {
            $start = $year->start_date->toDateString();
            $end = $year->end_date->toDateString();
            $request->validate(['date' => ['sometimes', 'date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end"]]);
            $date = $request->input('date', $year->referenceDate());
            $classes = $year->classes()->select(['id', 'name', 'grade_level', 'homeroom_teacher_id'])
                ->with('homeroomTeacher:id,name')
                ->withExists(['placedStudents as has_history'])
                ->withCount(['placedStudents as students_count' => fn ($q) => $q
                    ->when($date >= $today, fn ($q) => $q->where('students.status', 'active'))
                    ->where('student_placements.start_date', '<=', $date)->where('student_placements.end_date', '>=', $date)])
                ->orderBy('grade_level')->orderBy('name')->get();
        }

        return Inertia::render('classes', [
            'years' => $years, 'selectedId' => $year?->id, 'classes' => $classes,
            'teachers' => $this->teachers()->orderBy('name')->get(['id', 'name', 'username']),
            'actions' => array_map(fn ($key) => SchoolAccess::ACTIONS[$key], SchoolAccess::templates()['homeroom_teacher']),
            'date' => $date, 'today' => $today, 'place' => $request->integer('place'),
        ]);
    }

    public function save(Request $request, int $year, ?int $class = null): RedirectResponse
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => $request->string('name')->squish()->toString()]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:30', 'grade_level' => 'required|integer|between:7,9',
            'academic_year_id' => ['sometimes', 'integer', "in:$year"],
            'homeroom_teacher_id' => 'nullable|integer|min:1',
        ], [
            'name.required' => 'Isi nama kelas.', 'name.max' => 'Nama maksimal 30 karakter.',
            'grade_level.between' => 'Pilih tingkat 7–9.', 'academic_year_id.in' => 'Buat kelas baru untuk semester lain.',
        ]);
        unset($data['academic_year_id']);
        DB::transaction(function () use ($year, $class, $data, $request) {
            $target = AcademicYear::lockForUpdate()->findOrFail($year);
            $room = $class === null ? new SchoolClass : $target->classes()->lockForUpdate()->findOrFail($class);
            if ($target->classes()->when($class !== null, fn ($q) => $q->whereKeyNot($class))->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw ValidationException::withMessages(['name' => 'Nama kelas sudah digunakan pada semester ini.']);
            }
            $old = $room->homeroom_teacher_id;
            $room->fill($data);
            $id = $room->homeroom_teacher_id;
            $teacher = $id === null ? null : $this->teachers()->lockForUpdate()->find($id);
            if ($id !== null && ! $teacher) {
                throw ValidationException::withMessages(['homeroom_teacher_id' => 'Pilih petugas aktif dengan tugas wali kelas.']);
            }
            $target->classes()->save($room);
            if ((int) $old !== (int) $id) {
                if ($old) {
                    $this->changeAccess($room, User::lockForUpdate()->findOrFail($old), $request->user(), false);
                }
                if ($teacher) {
                    $this->changeAccess($room, $teacher, $request->user(), true);
                }
            }
        }, 3);

        return back();
    }

    private function changeAccess(SchoolClass $room, User $user, User $actor, bool $grant): void
    {
        $before = SchoolAccess::snapshot($user);
        $keys = ['class_id' => $room->id, 'user_id' => $user->id];
        $permissions = DB::table('class_permissions')->where($keys);
        if ($grant) {
            $existing = $permissions->pluck('action')->all();
            foreach (array_diff(SchoolAccess::templates()['homeroom_teacher'], $existing) as $action) {
                DB::table('class_permissions')->insert($keys + ['action' => $action, 'from_homeroom' => true]);
            }
        } else {
            $permissions->where('from_homeroom', true)->delete();
        }
        SchoolAccess::audit($user, $actor, $before);
        SecurityAudit::record($grant ? 'homeroom.assigned' : 'homeroom.removed', $user, $actor);
    }

    public function destroy(Request $request, int $year, int $class): RedirectResponse
    {
        DB::transaction(function () use ($request, $year, $class) {
            $target = AcademicYear::lockForUpdate()->findOrFail($year);
            $room = $target->classes()->lockForUpdate()->findOrFail($class);
            if ($room->students()->exists() || $room->placedStudents()->exists()) {
                throw ValidationException::withMessages(['class' => 'Kelas dengan siswa atau riwayat penempatan tidak dapat dihapus.']);
            }
            $users = User::whereIn('id', DB::table('class_permissions')->select('user_id')->where('class_id', $class))->lockForUpdate()->get();
            $before = $users->mapWithKeys(fn ($user) => [$user->id => SchoolAccess::snapshot($user)]);
            $room->delete();
            foreach ($users as $user) {
                SchoolAccess::audit($user, $request->user(), $before[$user->id]);
                SecurityAudit::record('permissions.changed', $user, $request->user());
            }
        }, 3);

        return back();
    }
}
