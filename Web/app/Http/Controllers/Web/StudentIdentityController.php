<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStudentProfileRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\StudentProfileService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** OSA corrects a student's locked ID number or QR code (final audit H-08). */
class StudentIdentityController extends Controller
{
    public function index(Request $request): View
    {
        $studentId = $request->query('student');
        $student = Str::isUuid($studentId) ? $this->students()->find($studentId) : null;

        return view('dashboard.student-ids.index', [
            'student' => $student,
            'history' => $student
                ? AuditLog::with('admin')
                    ->where('target_id', $student->id)
                    ->whereIn('action', ['student-identity-registered', 'student-identity-corrected'])
                    ->latest()
                    ->limit(20)
                    ->get()
                : collect(),
        ]);
    }

    public function update(Request $request, string $student, StudentProfileService $profiles): RedirectResponse
    {
        $student = $this->students()->findOrFail($student);
        $data = $request->validate([
            'student_id_number' => [
                'nullable',
                'string',
                ...($request->input('student_id_number') === $student->student_id_number ? [] : ['regex:'.UpdateStudentProfileRequest::STUDENT_ID_FORMAT]),
                Rule::unique('users', 'student_id_number')->ignore($student->id),
            ],
            'qr_code_value' => ['nullable', 'string', 'max:255', Rule::unique('users', 'qr_code_value')->ignore($student->id)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'student_id_number.regex' => 'Enter a valid student ID number, example: 23-72634.',
            'student_id_number.unique' => $this->takenMessage('student_id_number', $request->input('student_id_number'), 'student ID number'),
            'qr_code_value.unique' => $this->takenMessage('qr_code_value', $request->input('qr_code_value'), 'QR code'),
            'reason.required' => 'Enter the reason for this correction.',
        ]);

        $changed = $profiles->correctIdentity($student, $request->user(), [
            'student_id_number' => $data['student_id_number'] ?? null,
            'qr_code_value' => $data['qr_code_value'] ?? null,
        ], $data['reason']);

        $back = redirect()->route('dashboard.student-ids', ['student' => $student->id]);

        return $changed
            ? $back->with('success', "Student ID details updated for {$student->name}.")
            : $back->with('success', 'Nothing was changed.');
    }

    public function moveToStaff(Request $request, string $student, StudentProfileService $profiles): RedirectResponse
    {
        $student = $this->students()->findOrFail($student);
        $data = $request->validate(['staff_reason' => ['required', 'string', 'max:1000']], ['staff_reason.required' => 'Enter the reason for this change.']);
        $profiles->moveToStaff($student, $request->user(), $data['staff_reason']);

        return redirect()->route('dashboard.student-ids')->with('success', "{$student->name} now has a staff account.");
    }

    private function students(): Builder
    {
        return User::query()->where('user_type', 'student');
    }

    private function takenMessage(string $column, mixed $value, string $label): string
    {
        $owner = is_string($value) ? User::where($column, $value)->first(['name', 'email']) : null;

        return "This {$label} is registered to ".($owner ? "{$owner->name} ({$owner->email})" : 'another account').'. Clear it there first.';
    }
}
