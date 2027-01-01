<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    private const STATUSES = ['active', 'graduated', 'transferred', 'inactive'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $students = Student::query()->select('students.id', 'students.full_name', 'students.gender', 'students.status',
            'students.student_number', 'students.national_student_number', 'students.biometric_user_id', 'students.class_id');
        $classColumn = 'students.class_id';
        if ($date = $filters['date'] ?? null) {
            $students->join('student_placements as p', 'p.student_id', '=', 'students.id')
                ->where('p.start_date', '<=', $date)->where('p.end_date', '>=', $date);
            $classColumn = 'p.class_id';
        }
        if (($filters['q'] ?? null) !== null) {
            $pattern = '%'.$filters['q'].'%';
            $students->where(fn ($q) => $q->whereLike('student_number', $pattern)->orWhereLike('full_name', $pattern));
        }

        return Inertia::render('students', [
            'filters' => $filters,
            'classes' => SchoolClass::join('academic_years as y', 'y.id', '=', 'classes.academic_year_id')
                ->orderByDesc('y.start_date')->orderBy('classes.name')
                ->get(['classes.id', 'classes.name', 'y.name as year', 'y.semester']),
            'students' => $students->addSelect($classColumn.' as displayed_class_id')
                ->when($filters['class_id'] ?? null, fn ($q, $id) => $q->where($classColumn, $id))
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->orderBy('full_name')->orderBy('students.id')->paginate(20)->withQueryString(),
        ]);
    }

    public function save(Request $request, ?int $student = null): RedirectResponse
    {
        $profile = $student === null ? new Student : Student::findOrFail($student);
        $rules = [
            'full_name' => ['required', 'string', 'max:120'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'status' => ['required', Rule::in(self::STATUSES)],
            'class_id' => $profile->exists ? ['prohibited'] : ['required', 'integer', 'exists:classes,id'],
            'student_number' => ['required', 'string', 'max:30', Rule::unique('students')->ignore($profile)],
            'national_student_number' => ['nullable', 'string', 'max:20', Rule::unique('students')->ignore($profile)],
            'biometric_user_id' => ['nullable', 'string', 'max:50', Rule::unique('students')->ignore($profile)],
        ];
        $messages = [
            'unique' => ':attribute sudah digunakan siswa lain. Periksa kembali pengenal ini.',
            'required' => ':attribute wajib diisi.',
            'max.string' => ':attribute maksimal :max karakter.',
            'class_id.prohibited' => 'Gunakan menu Kelas untuk memindahkan siswa.',
            'class_id.exists' => 'Kelas tidak ditemukan.',
            'in' => 'Pilihan :attribute tidak valid.',
        ];
        $labels = ['student_number' => 'NIS', 'national_student_number' => 'NISN', 'biometric_user_id' => 'ID mesin',
            'full_name' => 'Nama lengkap', 'gender' => 'Jenis kelamin', 'class_id' => 'Kelas'];
        $data = $request->validate($rules, $messages, $labels);
        if ($profile->exists) {
            unset($data['class_id']);
        }
        try {
            DB::transaction(function () use ($student, $data) {
                if ($student === null) {
                    Student::create($data);
                } else {
                    Student::lockForUpdate()->findOrFail($student)->update($data);
                }
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Another request may have committed an identifier after validation.
            $request->validate($rules, $messages, $labels);
            throw $exception;
        }

        return back();
    }
}
