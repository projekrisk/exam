<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamScoreArchive;
use App\Models\ExamScoreArchiveItem;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Services\ExamScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExamController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $mode = trim((string) $request->query('mode', ''));
        $status = trim((string) $request->query('status', ''));

        $now = now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $exams = Exam::with(['subject', 'questionBank', 'creator'])
            ->when($user->isGuru(), fn ($q) => $q->where(fn ($sub) => $sub
                ->where('created_by', $user->id)
                ->orWhereHas('questionBank', fn ($qb) => $qb->where('teacher_id', $user->id))))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('title', 'like', "%{$search}%")
                ->orWhere('session_name', 'like', "%{$search}%")
                ->orWhereHas('subject', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))))
            ->when(in_array($mode, ['terpusat', 'mandiri'], true), fn ($q) => $q->where('execution_mode', $mode))
            ->when($status !== '', function ($q) use ($status, $now) {
                if ($status === 'draft') {
                    $q->where('status', 'draft');
                } elseif ($status === 'waiting') {
                    $q->whereNotIn('status', ['draft', 'finished'])
                        ->where('start_at', '>', $now);
                } elseif ($status === 'ongoing') {
                    $q->whereNotIn('status', ['draft', 'finished'])
                        ->where('start_at', '<=', $now)
                        ->where('end_at', '>=', $now);
                } elseif ($status === 'finished') {
                    $q->where(function ($sub) use ($now) {
                        $sub->where('status', 'finished')
                            ->orWhere(fn ($s) => $s->where('status', '!=', 'draft')->where('end_at', '<', $now));
                    });
                }
            })
            ->orderByRaw("CASE
                WHEN status NOT IN ('draft', 'finished') AND start_at <= ? AND end_at >= ? THEN 1
                WHEN status NOT IN ('draft', 'finished') AND start_at > ? THEN 2
                WHEN status = 'draft' THEN 3
                ELSE 4
            END ASC", [$nowStr, $nowStr, $nowStr])
            ->orderByRaw("CASE WHEN status NOT IN ('draft', 'finished') AND end_at >= ? THEN start_at END ASC", [$nowStr])
            ->orderByDesc('start_at')
            ->paginate(10)
            ->withQueryString();

        $exams->getCollection()->each->refreshTokenIfNeeded();

        $studentCountsByClass = Student::where('is_active', true)
            ->whereNotNull('kelas')
            ->selectRaw('kelas, COUNT(*) as total')
            ->groupBy('kelas')
            ->pluck('total', 'kelas');

        $targetCounts = [];
        foreach ($exams->getCollection() as $exam) {
            $count = 0;
            foreach ($studentCountsByClass as $kelas => $classTotal) {
                if ($exam->isAvailableForClass((string) $kelas)) {
                    $count += (int) $classTotal;
                }
            }
            $targetCounts[$exam->id] = $count;
        }

        return view('exams.index', compact('exams', 'targetCounts', 'search', 'mode', 'status'));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $banks = $this->availableBanks($user);
        $classes = Student::select('kelas')->distinct()->pluck('kelas')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $exam = null;

        return view('exams.form', compact('exam', 'banks', 'classes'));
    }

    public function destroy(Request $request, Exam $exam): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isAdmin() && (int) $exam->created_by !== (int) $user->id) {
            abort(403, 'Anda tidak berhak menghapus jadwal ujian ini.');
        }

        if ($exam->effectiveStatus() === 'ongoing') {
            return back()->with('error', 'Jadwal ujian yang sedang berlangsung tidak dapat dihapus.');
        }

        $title = $exam->title;
        $exam->delete();

        return back()->with('success', "Jadwal ujian {$title} berhasil dihapus.");
    }

    public function edit(Request $request, Exam $exam): View|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeExamAccess($request, $exam);

        if (! $user->isSuperAdmin()) {
            if ((int) $exam->created_by !== (int) $user->id) {
                return redirect()->route('exams.index')->with('toast_error', 'Hanya pembuat jadwal ujian yang dapat mengedit jadwal ini.');
            }

            $status = $exam->effectiveStatus();
            $canEdit = $user->isAdmin()
                ? in_array($status, ['draft', 'waiting', 'finished'], true)
                : ($status === 'finished' && $exam->scores_released);

            if (! $canEdit) {
                $msg = match (true) {
                    $status === 'ongoing' => 'Ujian sedang berlangsung sehingga jadwal tidak dapat diedit.',
                    $user->isGuru() && $status === 'finished' && ! $exam->scores_released => 'Panitia belum merilis nilai ujian ini.',
                    default => 'Ujian belum selesai sehingga jadwal tidak dapat diedit.',
                };

                return redirect()->route('exams.index')->with('toast_error', $msg);
            }
        }

        $banks = $this->availableBanks($user, $exam->id);
        $classes = Student::select('kelas')->distinct()->pluck('kelas')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('exams.form', compact('exam', 'banks', 'classes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'question_bank_id' => ['required', 'exists:question_banks,id'],
            'execution_mode' => ['required', 'in:mandiri,terpusat'],
            'session_name' => ['nullable', 'string', 'max:64'],
            'target_classes' => ['nullable', 'array'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:360'],
            'min_submit_remaining_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'require_token' => ['boolean'],
            'token_refresh_minutes' => ['nullable', 'integer', 'in:0,15,30,45,60'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
            'violation_mode' => ['required', 'in:strict,standard'],
            'max_violations' => ['required', 'integer', 'min:1', 'max:20'],
            'show_score' => ['boolean'],
        ]);

        $bank = QuestionBank::findOrFail($validated['question_bank_id']);
        if ($user->isGuru() && $bank->teacher_id !== $user->id) {
            abort(403);
        }

        $mode = $user->isGuru() ? 'mandiri' : $validated['execution_mode'];
        $finalClasses = $this->resolveTargetClasses($bank, $validated['target_classes'] ?? []);

        $now = now();
        $startAt = \Carbon\Carbon::parse($validated['start_at']);
        $endAt = \Carbon\Carbon::parse($validated['end_at']);
        $initialStatus = $now->lt($startAt) ? 'scheduled' : ($now->gt($endAt) ? 'finished' : 'active');

        Exam::create([
            'title' => $validated['title'],
            'question_bank_id' => $bank->id,
            'subject_id' => $bank->subject_id,
            'created_by' => $user->id,
            'execution_mode' => $mode,
            'session_name' => $validated['session_name'] ?? null,
            'target_classes' => $finalClasses,
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'],
            'duration_minutes' => $validated['duration_minutes'],
            'min_submit_remaining_minutes' => (int) ($validated['min_submit_remaining_minutes'] ?? 10),
            'token' => Exam::generateToken(),
            'require_token' => $request->boolean('require_token', true),
            'token_refresh_minutes' => ! empty($validated['token_refresh_minutes']) ? (int) $validated['token_refresh_minutes'] : null,
            'token_updated_at' => now(),
            'shuffle_questions' => $request->boolean('shuffle_questions', true),
            'shuffle_options' => $request->boolean('shuffle_options', true),
            'violation_mode' => $validated['violation_mode'],
            'max_violations' => $validated['max_violations'],
            'show_score' => $request->boolean('show_score', false),
            'status' => $initialStatus,
        ]);

        return redirect()->route('exams.index')->with('toast_success', 'Jadwal ujian berhasil dibuat dan diaktifkan.');
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeExamAccess($request, $exam);

        if (! $user->isSuperAdmin()) {
            if ((int) $exam->created_by !== (int) $user->id) {
                return redirect()->route('exams.index')->with('toast_error', 'Hanya pembuat jadwal ujian yang dapat mengubah jadwal ini.');
            }

            $status = $exam->effectiveStatus();
            $canEdit = $user->isAdmin()
                ? in_array($status, ['draft', 'waiting', 'finished'], true)
                : ($status === 'finished' && $exam->scores_released);

            if (! $canEdit) {
                $msg = match (true) {
                    $status === 'ongoing' => 'Ujian sedang berlangsung sehingga jadwal tidak dapat diubah.',
                    $user->isGuru() && $status === 'finished' && ! $exam->scores_released => 'Panitia belum merilis nilai ujian ini.',
                    default => 'Ujian belum selesai sehingga jadwal tidak dapat diubah.',
                };

                return redirect()->route('exams.index')->with('toast_error', $msg);
            }
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'question_bank_id' => ['required', 'exists:question_banks,id'],
            'execution_mode' => ['required', 'in:mandiri,terpusat'],
            'session_name' => ['nullable', 'string', 'max:64'],
            'target_classes' => ['nullable', 'array'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:360'],
            'min_submit_remaining_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'require_token' => ['boolean'],
            'token_refresh_minutes' => ['nullable', 'integer', 'in:0,15,30,45,60'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
            'violation_mode' => ['required', 'in:strict,standard'],
            'max_violations' => ['required', 'integer', 'min:1', 'max:20'],
            'show_score' => ['boolean'],
            'status' => ['required', 'in:draft,scheduled,active,finished'],
        ]);

        $bank = QuestionBank::findOrFail($validated['question_bank_id']);
        if ($user->isGuru() && $bank->teacher_id !== $user->id) {
            abort(403);
        }

        $mode = $user->isGuru() ? 'mandiri' : $validated['execution_mode'];
        $finalClasses = $this->resolveTargetClasses($bank, $validated['target_classes'] ?? []);

        $exam->update([
            'title' => $validated['title'],
            'question_bank_id' => $bank->id,
            'subject_id' => $bank->subject_id,
            'execution_mode' => $mode,
            'session_name' => $validated['session_name'] ?? null,
            'target_classes' => $finalClasses,
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'],
            'duration_minutes' => $validated['duration_minutes'],
            'min_submit_remaining_minutes' => (int) ($validated['min_submit_remaining_minutes'] ?? 10),
            'require_token' => $request->boolean('require_token', false),
            'token_refresh_minutes' => ! empty($validated['token_refresh_minutes']) ? (int) $validated['token_refresh_minutes'] : null,
            'shuffle_questions' => $request->boolean('shuffle_questions', false),
            'shuffle_options' => $request->boolean('shuffle_options', false),
            'violation_mode' => $validated['violation_mode'],
            'max_violations' => $validated['max_violations'],
            'show_score' => $request->boolean('show_score', false),
            'status' => $validated['status'],
        ]);

        return redirect()->route('exams.index')->with('toast_success', 'Jadwal ujian berhasil diperbarui.');
    }

    private function availableBanks($user, ?int $exceptExamId = null)
    {
        return QuestionBank::with(['subject', 'teacher:id,name'])
            ->whereDoesntHave('exams', function ($q) use ($exceptExamId) {
                if ($exceptExamId) {
                    $q->where('id', '!=', $exceptExamId);
                }
            })
            ->when($user->isGuru(), fn ($q) => $q->where('teacher_id', $user->id))
            ->when(! $user->isGuru(), fn ($q) => $q->where('is_ready', true))
            ->orderBy('title')
            ->get();
    }

    private function resolveTargetClasses(QuestionBank $bank, array $selectedClasses): array
    {
        $bankClasses = $bank->target_classes ?? [];

        return empty($bankClasses) ? ['ALL'] : $bankClasses;
    }

    public function regenerateToken(Exam $exam): RedirectResponse
    {
        if ($exam->effectiveStatus() === 'finished') {
            return back()->with('toast_error', 'Ujian sudah selesai sehingga token tidak dapat diubah.');
        }

        $exam->update([
            'token' => Exam::generateToken(),
            'token_updated_at' => now(),
        ]);

        return back()->with('toast_success', "Token baru ujian: {$exam->token}");
    }

    public function updateStatus(Request $request, Exam $exam): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:draft,scheduled,active,finished']]);
        $exam->update(['status' => $validated['status']]);

        return back()->with('toast_success', 'Status ujian diperbarui.');
    }

    public function releaseScores(Exam $exam): RedirectResponse
    {
        $exam->update([
            'scores_released' => true,
            'scores_released_at' => now(),
            'show_score' => true,
        ]);

        return back()->with('toast_success', 'Nilai ujian berhasil dirilis.');
    }

    public function monitor(Request $request, Exam $exam): View
    {
        $this->authorizeExamAccess($request, $exam);
        $exam->refreshTokenIfNeeded();
        $exam->load(['subject', 'questionBank']);

        $totalQuestions = $exam->questionBank ? $exam->questionBank->questions()->count() : 0;

        $allActiveClasses = Student::where('is_active', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->pluck('kelas');
        $targetClasses = $allActiveClasses
            ->filter(fn (string $c) => $exam->isAvailableForClass($c))
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values();

        $baseAttemptQuery = ExamAttempt::where('exam_id', $exam->id);
        $attemptStudentIds = (clone $baseAttemptQuery)->pluck('student_id');

        $targetStudentsBase = Student::query()->where(function ($q) use ($targetClasses, $attemptStudentIds) {
            $q->where(function ($sq) use ($targetClasses) {
                $sq->where('is_active', true);
                if ($targetClasses->isNotEmpty()) {
                    $sq->whereIn('kelas', $targetClasses);
                } else {
                    $sq->whereRaw('1 = 0');
                }
            });
            if ($attemptStudentIds->isNotEmpty()) {
                $q->orWhereIn('id', $attemptStudentIds);
            }
        });

        $totalTarget = (clone $targetStudentsBase)->count();
        $startedCount = $attemptStudentIds->unique()->count();
        $summary = [
            'total' => $totalTarget,
            'not_started' => max(0, $totalTarget - $startedCount),
            'in_progress' => (clone $baseAttemptQuery)->where('status', 'in_progress')->count(),
            'locked' => (clone $baseAttemptQuery)->where('status', 'locked')->count(),
            'submitted' => (clone $baseAttemptQuery)->whereIn('status', ['submitted', 'auto_submitted'])->count(),
        ];

        $classes = (clone $targetStudentsBase)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->pluck('kelas')
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values();
        $rooms = (clone $targetStudentsBase)
            ->whereNotNull('ruang')
            ->where('ruang', '!=', '')
            ->distinct()
            ->pluck('ruang')
            ->sort(fn (string $a, string $b) => strnatcasecmp($a, $b))
            ->values();

        $kelas = trim((string) $request->query('kelas', ''));
        $ruang = trim((string) $request->query('ruang', ''));
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $students = (clone $targetStudentsBase)
            ->when($kelas !== '', fn ($q) => $q->where('kelas', $kelas))
            ->when($ruang !== '', fn ($q) => $q->where('ruang', $ruang))
            ->when($search !== '', fn ($q) => $q->where(function ($sq) use ($search) {
                $sq->where('name', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%");
            }))
            ->when($statusFilter === 'not_started', fn ($q) => $q->whereDoesntHave('attempts', fn ($aq) => $aq->where('exam_id', $exam->id)))
            ->when(in_array($statusFilter, ['in_progress', 'locked'], true), fn ($q) => $q->whereHas('attempts', fn ($aq) => $aq->where('exam_id', $exam->id)->where('status', $statusFilter)))
            ->when($statusFilter === 'submitted', fn ($q) => $q->whereHas('attempts', fn ($aq) => $aq->where('exam_id', $exam->id)->whereIn('status', ['submitted', 'auto_submitted'])))
            ->orderBy('kelas')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $attemptsByStudent = ExamAttempt::with(['violations'])
            ->withCount(['answers as answered_count' => fn ($q) => $q->whereNotNull('answer_data')])
            ->where('exam_id', $exam->id)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->keyBy('student_id');

        $tokenRemainingSeconds = $this->computeTokenRemainingSeconds($exam);

        return view('exams.monitor', compact(
            'exam',
            'students',
            'attemptsByStudent',
            'summary',
            'totalQuestions',
            'classes',
            'rooms',
            'kelas',
            'ruang',
            'search',
            'statusFilter',
            'tokenRemainingSeconds'
        ));
    }

    public function tokenStatus(Request $request, Exam $exam): \Illuminate\Http\JsonResponse
    {
        $this->authorizeExamAccess($request, $exam);
        $exam->refreshTokenIfNeeded();
        $exam->refresh();

        $status = $exam->effectiveStatus();

        return response()->json([
            'token' => $status === 'finished' ? '-' : ($exam->require_token ? $exam->token : 'TANPA TOKEN'),
            'require_token' => (bool) $exam->require_token,
            'status' => $status,
            'refresh_minutes' => $exam->token_refresh_minutes ? (int) $exam->token_refresh_minutes : null,
            'remaining_seconds' => $this->computeTokenRemainingSeconds($exam),
        ]);
    }

    private function computeTokenRemainingSeconds(Exam $exam): ?int
    {
        if (! $exam->require_token || ! $exam->token_refresh_minutes || $exam->effectiveStatus() !== 'ongoing') {
            return null;
        }

        $lastUpdated = $exam->token_updated_at ?? $exam->updated_at ?? $exam->created_at;
        if (! $lastUpdated) {
            return (int) $exam->token_refresh_minutes * 60;
        }

        $nextRefreshAt = $lastUpdated->copy()->addMinutes((int) $exam->token_refresh_minutes);

        return max(0, (int) now()->diffInSeconds($nextRefreshAt, false));
    }

    public function resetDevice(ExamAttempt $attempt): RedirectResponse
    {
        $attempt->update(['device_id' => null]);

        return back()->with('toast_success', "Sesi perangkat {$attempt->student->name} berhasil direset.");
    }

    public function unlockAttempt(ExamAttempt $attempt): RedirectResponse
    {
        $attempt->update(['status' => 'in_progress']);

        return back()->with('toast_success', "Akses ujian {$attempt->student->name} berhasil dibuka kembali.");
    }

    public function forceSubmit(ExamAttempt $attempt, ExamScoringService $scoringService): RedirectResponse
    {
        $attempt->update([
            'status' => 'auto_submitted',
            'submitted_at' => now(),
            'receipt_code' => $attempt->receipt_code ?? ('EXM-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4))),
        ]);

        $scoringService->gradeAttempt($attempt);

        return back()->with('toast_success', "Ujian {$attempt->student->name} dipaksa selesai & dinilai.");
    }

    public function bulkForceSubmit(Request $request, Exam $exam, ExamScoringService $scoringService): RedirectResponse
    {
        $this->authorizeExamAccess($request, $exam);

        $validated = $request->validate([
            'attempt_ids' => ['nullable', 'array'],
            'attempt_ids.*' => ['integer'],
        ]);

        $query = ExamAttempt::with('student')
            ->where('exam_id', $exam->id)
            ->whereIn('status', ['in_progress', 'locked']);

        if (! empty($validated['attempt_ids'])) {
            $query->whereIn('id', $validated['attempt_ids']);
        }

        $attempts = $query->get();

        if ($attempts->isEmpty()) {
            return back()->with('toast_error', 'Tidak ada peserta aktif/terkunci yang dapat dipaksa selesai.');
        }

        $now = now();
        DB::transaction(function () use ($attempts, $scoringService, $now) {
            foreach ($attempts as $attempt) {
                $attempt->update([
                    'status' => 'auto_submitted',
                    'submitted_at' => $now,
                    'receipt_code' => $attempt->receipt_code ?? ('EXM-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4))),
                ]);
                $scoringService->gradeAttempt($attempt);
            }
        });

        return back()->with('toast_success', "Berhasil memaksa selesai & menilai {$attempts->count()} peserta ujian.");
    }

    public function grade(Request $request, Exam $exam): View|RedirectResponse
    {
        $this->authorizeExamAccess($request, $exam);
        if ($exam->effectiveStatus() !== 'finished') {
            return redirect()->route('exams.index')->with('toast_error', 'Ujian belum selesai. Input nilai hanya dapat dilakukan setelah ujian selesai.');
        }
        if ($exam->execution_mode !== 'mandiri' && ! $exam->scores_released) {
            return redirect()->route('exams.index')->with('toast_error', 'Panitia belum merilis nilai ujian ini.');
        }
        $exam->load(['subject', 'questionBank.questions', 'scoreArchive']);
        $allQuestions = $exam->questionBank->questions;
        $objectiveQuestions = $allQuestions->where('type', '!=', 'uraian')->values();
        $essayQuestions = $allQuestions->where('type', 'uraian')->values();

        $kelas = trim((string) $request->query('kelas', ''));
        $search = trim((string) $request->query('q', ''));

        $allAttempts = ExamAttempt::with(['student', 'answers'])
            ->where('exam_id', $exam->id)
            ->whereIn('status', ['submitted', 'auto_submitted'])
            ->get();

        $classes = $allAttempts->pluck('student.kelas')
            ->filter()
            ->unique()
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values();

        $attempts = $allAttempts
            ->filter(function (ExamAttempt $att) use ($kelas, $search) {
                if ($kelas !== '' && (string) ($att->student->kelas ?? '') !== $kelas) {
                    return false;
                }
                if ($search !== '') {
                    $qLower = mb_strtolower($search);
                    $nameMatch = str_contains(mb_strtolower((string) ($att->student->name ?? '')), $qLower);
                    $nisMatch = str_contains(mb_strtolower((string) ($att->student->nis ?? '')), $qLower);
                    if (! $nameMatch && ! $nisMatch) {
                        return false;
                    }
                }
                return true;
            })
            ->sort(fn (ExamAttempt $a, ExamAttempt $b) => strnatcasecmp(
                (string) ($a->student->name ?? ''),
                (string) ($b->student->name ?? '')
            ))
            ->values();

        return view('exams.grade', compact('exam', 'objectiveQuestions', 'essayQuestions', 'attempts', 'classes', 'kelas', 'search'));
    }

    public function saveEssayGrade(Request $request, ExamAttempt $attempt, ExamScoringService $scoringService): RedirectResponse
    {
        $exam = $attempt->exam;
        $this->authorizeExamAccess($request, $exam);
        if ($exam->effectiveStatus() !== 'finished') {
            return redirect()->route('exams.index')->with('toast_error', 'Ujian belum selesai. Input nilai hanya dapat dilakukan setelah ujian selesai.');
        }
        if ($exam->execution_mode !== 'mandiri' && ! $exam->scores_released) {
            return redirect()->route('exams.index')->with('toast_error', 'Panitia belum merilis nilai ujian ini.');
        }
        if ($exam->scores_finalized) {
            return back()->with('toast_error', 'Nilai ujian ini sudah difinalisasi dan dikunci.');
        }

        $validated = $request->validate([
            'scores' => ['nullable', 'array'],
            'scores.*' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'array'],
            'manual_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attempt_note' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (($validated['scores'] ?? []) as $questionId => $score) {
            ExamAnswer::updateOrCreate(
                ['attempt_id' => $attempt->id, 'question_id' => (int) $questionId],
                [
                    'score' => (float) $score,
                    'is_graded' => true,
                    'teacher_note' => $validated['notes'][$questionId] ?? null,
                ]
            );
        }

        $scoringService->gradeAttempt($attempt);

        $hasManualScore = isset($validated['manual_score']) && $validated['manual_score'] !== null && $validated['manual_score'] !== '';
        $manualInt = $hasManualScore ? min(100, max(0, (int) round((float) $validated['manual_score']))) : null;
        $attempt->update([
            'manual_score' => $manualInt,
            'final_score' => $hasManualScore ? $manualInt : $attempt->fresh()->final_score,
            'grading_status' => 'final',
            'teacher_note' => $validated['attempt_note'] ?? null,
        ]);

        return back()->with('toast_success', "Nilai {$attempt->student->name} berhasil disimpan.");
    }

    public function finalizeScores(Request $request, Exam $exam): RedirectResponse
    {
        $this->authorizeExamAccess($request, $exam);
        if ($exam->effectiveStatus() !== 'finished') {
            return redirect()->route('exams.index')->with('toast_error', 'Ujian belum selesai.');
        }
        if ($exam->execution_mode !== 'mandiri' && ! $exam->scores_released) {
            return redirect()->route('exams.index')->with('toast_error', 'Panitia belum merilis nilai ujian ini.');
        }
        if ($exam->scores_finalized) {
            return redirect()->route('score-archives.index')->with('toast_info', 'Nilai ujian ini sudah difinalisasi sebelumnya.');
        }

        $exam->load(['subject', 'questionBank.teacher', 'questionBank.questions', 'creator']);
        $teacher = $exam->questionBank?->teacher ?? $exam->creator;
        $user = $request->user();
        $questions = $exam->questionBank?->questions ?? collect();
        $totalQuestions = $questions->count();
        $objectiveQuestions = $questions->where('type', '!=', 'uraian');
        $objectiveCount = $objectiveQuestions->count();
        $essayCount = $questions->where('type', 'uraian')->count();

        $archive = DB::transaction(function () use ($exam, $teacher, $user, $totalQuestions, $objectiveQuestions, $objectiveCount, $essayCount) {
            $exam->update([
                'scores_finalized' => true,
                'scores_finalized_at' => now(),
                'scores_finalized_by' => $user->id,
            ]);

            $attempts = ExamAttempt::with(['student', 'answers'])
                ->where('exam_id', $exam->id)
                ->whereIn('status', ['submitted', 'auto_submitted'])
                ->get();

            $archive = ExamScoreArchive::updateOrCreate(
                ['exam_id' => $exam->id],
                [
                    'question_bank_id' => $exam->question_bank_id,
                    'subject_id' => $exam->subject_id,
                    'subject_name' => $exam->subject?->name ?? '-',
                    'teacher_id' => $teacher?->id,
                    'teacher_name' => $teacher?->name ?? '-',
                    'finalized_by' => $user->id,
                    'finalized_by_name' => $user->name,
                    'exam_title' => $exam->title,
                    'session_name' => $exam->session_name,
                    'execution_mode' => $exam->execution_mode,
                    'exam_date' => $exam->start_at,
                    'total_participants' => $attempts->count(),
                    'total_questions' => $totalQuestions,
                    'objective_count' => $objectiveCount,
                    'essay_count' => $essayCount,
                    'max_violations' => (int) ($exam->max_violations ?? 3),
                    'finalized_at' => now(),
                ]
            );

            $archive->items()->delete();
            foreach ($attempts as $attempt) {
                if (! $attempt->student) {
                    continue;
                }
                $answersByQ = $attempt->answers->keyBy('question_id');
                $answeredCount = $attempt->answers->filter(fn ($a) => ! empty($a->answer_data))->count();
                $objectiveCorrect = 0;
                foreach ($objectiveQuestions as $q) {
                    $ans = $answersByQ->get($q->id);
                    if ($ans && (float) $ans->score >= (float) $q->weight && (float) $q->weight > 0) {
                        $objectiveCorrect++;
                    }
                }
                $objectiveWrong = max(0, $objectiveCount - $objectiveCorrect);

                ExamScoreArchiveItem::create([
                    'exam_score_archive_id' => $archive->id,
                    'student_id' => $attempt->student_id,
                    'student_nis' => $attempt->student->nis,
                    'student_nisn' => $attempt->student->nisn,
                    'student_name' => $attempt->student->name,
                    'student_kelas' => $attempt->student->kelas,
                    'student_ruang' => $attempt->student->ruang,
                    'answered_count' => $answeredCount,
                    'objective_correct' => $objectiveCorrect,
                    'objective_wrong' => $objectiveWrong,
                    'objective_score' => (float) $attempt->objective_score,
                    'essay_score' => (float) $attempt->essay_score,
                    'manual_score' => $attempt->manual_score !== null ? (float) $attempt->manual_score : null,
                    'final_score' => (float) $attempt->final_score,
                    'violation_count' => (int) $attempt->violation_count,
                    'attempt_status' => $attempt->status,
                    'grading_status' => 'final',
                    'teacher_note' => $attempt->teacher_note,
                ]);
            }

            return $archive;
        });

        return redirect()->route('score-archives.show', $archive)
            ->with('toast_success', 'Nilai berhasil difinalisasi, dikunci, dan diarsipkan ke Daftar Nilai.');
    }

    public function exportResults(Request $request, Exam $exam, \App\Services\ExamExcelExportService $excelExport, ExamScoringService $scoringService): BinaryFileResponse|RedirectResponse
    {
        $this->authorizeExamAccess($request, $exam);
        if ($exam->effectiveStatus() !== 'finished') {
            return redirect()->route('exams.index')->with('toast_error', 'Ujian belum selesai. Nilai hanya dapat diunduh setelah ujian selesai.');
        }
        if ($request->user()->isGuru() && $exam->execution_mode !== 'mandiri' && ! $exam->scores_released) {
            return redirect()->route('exams.index')->with('toast_error', 'Panitia belum merilis nilai ujian ini.');
        }
        $exam->load(['subject', 'questionBank.questions']);
        $questions = $exam->questionBank?->questions ?? collect();
        $totalQuestions = $questions->count();
        $objectiveQuestions = $questions->where('type', '!=', 'uraian');
        $objectiveCount = $objectiveQuestions->count();
        $essayCount = $questions->where('type', 'uraian')->count();

        $pgQuestions = $questions->where('type', 'pg');
        $typeWeights = [
            'pg' => (float) $pgQuestions->sum('weight'),
            'pg_kompleks' => (float) $questions->where('type', 'pg_kompleks')->sum('weight'),
            'menjodohkan' => (float) $questions->where('type', 'menjodohkan')->sum('weight'),
            'benar_salah' => (float) $questions->where('type', 'benar_salah')->sum('weight'),
            'uraian' => (float) $questions->where('type', 'uraian')->sum('weight'),
        ];

        $attemptsByStudent = ExamAttempt::with(['student', 'answers'])
            ->where('exam_id', $exam->id)
            ->get()
            ->keyBy('student_id');

        $targetClasses = Student::where('is_active', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->pluck('kelas')
            ->filter(fn (string $c) => $exam->isAvailableForClass($c))
            ->values();

        $allStudents = Student::where(function ($q) use ($targetClasses, $attemptsByStudent) {
            $q->where(function ($sq) use ($targetClasses) {
                $sq->where('is_active', true);
                if ($targetClasses->isNotEmpty()) {
                    $sq->whereIn('kelas', $targetClasses);
                } else {
                    $sq->whereRaw('1 = 0');
                }
            });
            if ($attemptsByStudent->isNotEmpty()) {
                $q->orWhereIn('id', $attemptsByStudent->keys());
            }
        })
            ->get()
            ->sort(function (Student $a, Student $b) {
                $kelasCmp = $this->compareClassNames((string) $a->kelas, (string) $b->kelas);
                if ($kelasCmp !== 0) {
                    return $kelasCmp;
                }

                return strnatcasecmp((string) $a->name, (string) $b->name);
            })
            ->values();

        $rows = $allStudents->map(function (Student $student) use ($attemptsByStudent, $questions, $pgQuestions, $scoringService) {
            $attempt = $attemptsByStudent->get($student->id);

            if (! $attempt) {
                return [
                    'nis' => $student->nis ?? '-',
                    'name' => $student->name ?? '-',
                    'kelas' => $student->kelas ?? '-',
                    'ruang' => $student->ruang ?: '-',
                    'answered_count' => 0,
                    'pg_correct' => 0,
                    'pg_score' => 0,
                    'pgk_score' => 0,
                    'match_score' => 0,
                    'bs_score' => 0,
                    'essay_score' => 0,
                    'violation_count' => 0,
                    'status_label' => 'Tidak Mengerjakan',
                    'grading_label' => '-',
                ];
            }

            $answersByQ = $attempt->answers->keyBy('question_id');
            $answeredCount = $attempt->answers->filter(fn ($a) => ! empty($a->answer_data))->count();

            $resolveScore = function ($q, $ans) use ($scoringService): float {
                if (! $ans) {
                    return 0.0;
                }
                if ($ans->is_graded) {
                    return (float) $ans->score;
                }
                if ($q->type === 'uraian') {
                    return (($q->options['mode'] ?? 'manual') === 'auto_text')
                        ? $scoringService->scoreAutoEssay($q, $ans->answer_data ?? [])
                        : (float) $ans->score;
                }

                return $scoringService->scoreObjectiveQuestion($q, $ans->answer_data ?? []);
            };

            $pgCorrect = 0;
            foreach ($pgQuestions as $q) {
                $ans = $answersByQ->get($q->id);
                if ($ans && (float) $q->weight > 0 && $resolveScore($q, $ans) >= (float) $q->weight) {
                    $pgCorrect++;
                }
            }

            $sumByType = function (string $type) use ($questions, $answersByQ, $resolveScore): float {
                $sum = 0.0;
                foreach ($questions->where('type', $type) as $q) {
                    $sum += $resolveScore($q, $answersByQ->get($q->id));
                }
                return $sum;
            };

            $statusLabel = match ($attempt->status) {
                'submitted' => 'Selesai',
                'auto_submitted' => 'Selesai (Otomatis)',
                'locked' => 'Terkunci',
                default => 'Mengerjakan',
            };

            return [
                'nis' => $student->nis ?? '-',
                'name' => $student->name ?? '-',
                'kelas' => $student->kelas ?? '-',
                'ruang' => $student->ruang ?: '-',
                'answered_count' => $answeredCount,
                'pg_correct' => $pgCorrect,
                'pg_score' => $sumByType('pg'),
                'pgk_score' => $sumByType('pg_kompleks'),
                'match_score' => $sumByType('menjodohkan'),
                'bs_score' => $sumByType('benar_salah'),
                'essay_score' => $sumByType('uraian'),
                'violation_count' => (int) $attempt->violation_count,
                'status_label' => $statusLabel,
                'grading_label' => $attempt->grading_status === 'final' ? 'Selesai Dinilai' : 'Menunggu Koreksi',
            ];
        });

        $spreadsheet = $excelExport->buildWorkbook([
            'title' => $exam->title,
            'subject' => $exam->subject->name ?? '-',
            'mode' => $exam->execution_mode === 'terpusat' ? 'Terpusat' : 'Mandiri',
            'schedule' => $exam->start_at->translatedFormat('d M Y H:i') . ' WIB',
            'total_questions' => $totalQuestions,
            'objective_count' => $objectiveCount,
            'essay_count' => $essayCount,
            'pg_count' => $pgQuestions->count(),
            'type_weights' => $typeWeights,
            'has_type_breakdown' => true,
            'max_violations' => (int) $exam->max_violations,
        ], $rows);

        $filename = 'nilai_' . Str::slug($exam->title) . '.xlsx';
        $tempPath = storage_path('app/' . $filename);
        (new Xlsx($spreadsheet))->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend();
    }

    public function exportHtml(Request $request, Exam $exam, ExamScoringService $scoringService)
    {
        $this->authorizeExamAccess($request, $exam);
        if ($exam->effectiveStatus() !== 'finished') {
            return redirect()->route('exams.index')->with('toast_error', 'Ujian belum selesai. Rekap hanya dapat diunduh setelah ujian selesai.');
        }
        if ($request->user()->isGuru() && $exam->execution_mode !== 'mandiri' && ! $exam->scores_released) {
            return redirect()->route('exams.index')->with('toast_error', 'Panitia belum merilis nilai ujian ini.');
        }

        $exam->load(['subject', 'questionBank.questions']);
        $questions = $exam->questionBank?->questions ?? collect();
        $totalQuestions = $questions->count();
        $pgQuestions = $questions->where('type', 'pg');
        $pgCount = $pgQuestions->count();

        $attemptsByStudent = ExamAttempt::with(['student', 'answers'])
            ->where('exam_id', $exam->id)
            ->get()
            ->keyBy('student_id');

        $targetClasses = Student::where('is_active', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->pluck('kelas')
            ->filter(fn (string $c) => $exam->isAvailableForClass($c))
            ->values();

        $allStudents = Student::where(function ($q) use ($targetClasses, $attemptsByStudent) {
            $q->where(function ($sq) use ($targetClasses) {
                $sq->where('is_active', true);
                if ($targetClasses->isNotEmpty()) {
                    $sq->whereIn('kelas', $targetClasses);
                } else {
                    $sq->whereRaw('1 = 0');
                }
            });
            if ($attemptsByStudent->isNotEmpty()) {
                $q->orWhereIn('id', $attemptsByStudent->keys());
            }
        })
            ->get()
            ->sort(function (Student $a, Student $b) {
                $kelasCmp = $this->compareClassNames((string) $a->kelas, (string) $b->kelas);
                return $kelasCmp !== 0
                    ? $kelasCmp
                    : strnatcasecmp((string) $a->name, (string) $b->name);
            })
            ->values();

        $classes = $allStudents->pluck('kelas')
            ->filter()
            ->unique()
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values()
            ->all();

        $studentsPayload = $allStudents->map(function (Student $student) use ($attemptsByStudent, $questions, $pgCount, $scoringService) {
            $attempt = $attemptsByStudent->get($student->id);
            $answersByQ = $attempt ? $attempt->answers->keyBy('question_id') : collect();
            $answeredCount = $attempt ? $attempt->answers->filter(fn ($a) => ! empty($a->answer_data))->count() : 0;

            $resolveScore = function ($q, $ans) use ($scoringService): float {
                if (! $ans) {
                    return 0.0;
                }
                if ($ans->is_graded) {
                    return (float) $ans->score;
                }
                if ($q->type === 'uraian') {
                    return (($q->options['mode'] ?? 'manual') === 'auto_text')
                        ? $scoringService->scoreAutoEssay($q, $ans->answer_data ?? [])
                        : (float) $ans->score;
                }

                return $scoringService->scoreObjectiveQuestion($q, $ans->answer_data ?? []);
            };

            $typeTotals = ['pg' => 0.0, 'pg_kompleks' => 0.0, 'menjodohkan' => 0.0, 'benar_salah' => 0.0, 'uraian' => 0.0];
            $pgCorrect = 0;
            $details = [];

            foreach ($questions as $qIdx => $q) {
                $ans = $answersByQ->get($q->id);
                $earned = $resolveScore($q, $ans);
                $maxPts = (float) $q->weight;
                if (isset($typeTotals[$q->type])) {
                    $typeTotals[$q->type] += $earned;
                }
                if ($q->type === 'pg' && $maxPts > 0 && $earned >= $maxPts) {
                    $pgCorrect++;
                }

                $oData = $ans?->answer_data ?? [];
                $opts = $q->options ?? [];
                $studentAns = '-';
                $correctAns = '-';

                if ($q->type === 'pg') {
                    $selKey = $oData['selected'] ?? null;
                    $selOpt = collect($opts)->firstWhere('key', $selKey);
                    $corOpt = collect($opts)->first(fn ($o) => ! empty($o['is_correct']));
                    $studentAns = $selKey ? ($selKey . '. ' . ($selOpt['text'] ?? '')) : '(Tidak dijawab)';
                    $correctAns = $corOpt ? (($corOpt['key'] ?? '') . '. ' . ($corOpt['text'] ?? '')) : '-';
                } elseif ($q->type === 'pg_kompleks') {
                    $selKeys = is_array($oData['selected'] ?? null) ? $oData['selected'] : [];
                    $corKeys = collect($opts)->filter(fn ($o) => ! empty($o['is_correct']))->pluck('key')->all();
                    $studentAns = ! empty($selKeys) ? implode(', ', $selKeys) : '(Tidak dijawab)';
                    $correctAns = ! empty($corKeys) ? implode(', ', $corKeys) : '-';
                } elseif ($q->type === 'benar_salah') {
                    $resp = is_array($oData['statements'] ?? null) ? $oData['statements'] : [];
                    $studentAns = ! empty($resp)
                        ? collect($resp)->map(fn ($v, $k) => $k . ':' . ($v ? 'Benar' : 'Salah'))->implode(', ')
                        : '(Tidak dijawab)';
                    $correctAns = collect($opts)->map(fn ($o) => ($o['key'] ?? '') . ':' . (! empty($o['correct']) ? 'Benar' : 'Salah'))->implode(', ');
                } elseif ($q->type === 'menjodohkan') {
                    $matches = is_array($oData['matches'] ?? null) ? $oData['matches'] : [];
                    $studentAns = collect($opts)->map(fn ($p) => ($p['key'] ?? '') . '. ' . ($p['left'] ?? '') . ' → ' . (($matches[$p['key'] ?? ''] ?? '') ?: '-'))->implode(' | ');
                    $correctAns = collect($opts)->map(fn ($p) => ($p['key'] ?? '') . ' → ' . ($p['right'] ?? ''))->implode(' | ');
                } else {
                    $rawText = trim((string) ($oData['text'] ?? ''));
                    $onPaper = ! empty($oData['answered_on_paper']);
                    $studentAns = $rawText !== '' ? $rawText : ($onPaper ? '(Dikumpulkan di kertas)' : '(Tidak dijawab)');
                    $uMode = $opts['mode'] ?? 'manual';
                    $correctAns = $uMode === 'auto_text'
                        ? ('Kunci: ' . implode(', ', $opts['accepted_answers'] ?? []))
                        : 'Koreksi Manual';
                }

                $status = ! $attempt
                    ? 'none'
                    : ($q->type === 'uraian' && ($opts['mode'] ?? 'manual') !== 'auto_text' && ! ($ans?->is_graded)
                        ? 'manual'
                        : ($maxPts > 0 && $earned >= $maxPts ? 'correct' : ($earned > 0 ? 'partial' : 'wrong')));

                $details[] = [
                    'no' => $qIdx + 1,
                    'type' => match ($q->type) {
                        'pg' => 'Pilihan Ganda',
                        'pg_kompleks' => 'PG Kompleks',
                        'benar_salah' => 'Benar / Salah',
                        'menjodohkan' => 'Menjodohkan',
                        default => 'Uraian',
                    },
                    'question' => $q->question_text,
                    'student_answer' => $studentAns,
                    'correct_answer' => $correctAns,
                    'earned' => round($earned, 2),
                    'weight' => round($maxPts, 2),
                    'status' => $status,
                    'note' => $ans?->teacher_note,
                ];
            }

            $totalScore = round(array_sum($typeTotals), 2);
            $statusLabel = ! $attempt
                ? 'Tidak Mengerjakan'
                : match ($attempt->status) {
                    'submitted' => 'Selesai',
                    'auto_submitted' => 'Selesai (Otomatis)',
                    'locked' => 'Terkunci',
                    default => 'Mengerjakan',
                };

            return [
                'id' => $student->id,
                'nis' => $student->nis ?? '-',
                'name' => $student->name ?? '-',
                'kelas' => $student->kelas ?? '-',
                'ruang' => $student->ruang ?: '-',
                'took_exam' => (bool) $attempt,
                'status_label' => $statusLabel,
                'answered_count' => $answeredCount,
                'pg_correct' => $pgCorrect,
                'pg_count' => $pgCount,
                'pg_score' => round($typeTotals['pg'], 2),
                'pgk_score' => round($typeTotals['pg_kompleks'], 2),
                'match_score' => round($typeTotals['menjodohkan'], 2),
                'bs_score' => round($typeTotals['benar_salah'], 2),
                'essay_score' => round($typeTotals['uraian'], 2),
                'total_score' => $totalScore,
                'violation_count' => (int) ($attempt?->violation_count ?? 0),
                'details' => $details,
            ];
        })->values()->all();

        $html = view('exams.rekap_html', [
            'exam' => $exam,
            'totalQuestions' => $totalQuestions,
            'pgCount' => $pgCount,
            'classes' => $classes,
            'studentsData' => $studentsPayload,
        ])->render();

        $filename = 'rekap_' . Str::slug($exam->title) . '.html';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function absentSummary(Request $request): View
    {
        $user = $request->user();
        $kelas = trim((string) $request->query('kelas', ''));
        $date = trim((string) $request->query('date', ''));

        $exams = Exam::with(['subject', 'questionBank'])
            ->where('status', '!=', 'draft')
            ->when($user->isGuru(), fn ($q) => $q->where(fn ($sub) => $sub
                ->where('created_by', $user->id)
                ->orWhereHas('questionBank', fn ($qb) => $qb->where('teacher_id', $user->id))))
            ->when($date !== '', fn ($q) => $q->whereDate('start_at', $date))
            ->orderBy('start_at')
            ->get();

        $activeStudents = $this->sortedActiveStudents();
        $classes = $activeStudents->pluck('kelas')
            ->filter()
            ->unique()
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values();

        $attemptsByExam = ExamAttempt::whereIn('exam_id', $exams->pluck('id'))
            ->get(['exam_id', 'student_id'])
            ->groupBy('exam_id')
            ->map(fn ($items) => $items->pluck('student_id')->flip());

        $recaps = $exams->map(function (Exam $exam) use ($activeStudents, $attemptsByExam, $kelas) {
            $attemptedMap = $attemptsByExam->get($exam->id, collect());
            $target = $activeStudents->filter(fn (Student $st) => $exam->isAvailableForClass((string) $st->kelas));
            $filteredTarget = $kelas !== '' ? $target->where('kelas', $kelas) : $target;
            $absent = $filteredTarget->filter(fn (Student $st) => ! $attemptedMap->has($st->id))->values();

            return [
                'exam' => $exam,
                'target_count' => $filteredTarget->count(),
                'present_count' => $filteredTarget->count() - $absent->count(),
                'absent_students' => $absent,
            ];
        })->values();

        $settings = $this->loadSchoolSettings();

        return view('exams.absent_summary', compact('recaps', 'classes', 'kelas', 'date', 'settings'));
    }

    public function absentList(Request $request, Exam $exam): View
    {
        $this->authorizeExamAccess($request, $exam);
        $exam->load(['subject', 'questionBank']);

        $kelas = trim((string) $request->query('kelas', ''));
        $ruang = trim((string) $request->query('ruang', ''));

        $activeStudents = $this->sortedActiveStudents();
        $attemptedMap = ExamAttempt::where('exam_id', $exam->id)->pluck('student_id')->flip();

        $targetStudents = $activeStudents
            ->filter(fn (Student $st) => $exam->isAvailableForClass((string) $st->kelas))
            ->values();

        $classes = $targetStudents->pluck('kelas')
            ->filter()
            ->unique()
            ->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))
            ->values();

        $rooms = $targetStudents->pluck('ruang')
            ->filter(fn ($r) => trim((string) $r) !== '')
            ->unique()
            ->sort(fn (string $a, string $b) => strnatcasecmp($a, $b))
            ->values();

        $filteredTarget = $targetStudents
            ->when($kelas !== '', fn ($c) => $c->where('kelas', $kelas))
            ->when($ruang !== '', fn ($c) => $c->where('ruang', $ruang));

        $absentStudents = $filteredTarget
            ->filter(fn (Student $st) => ! $attemptedMap->has($st->id))
            ->values();

        $stats = [
            'target' => $filteredTarget->count(),
            'present' => $filteredTarget->count() - $absentStudents->count(),
            'absent' => $absentStudents->count(),
        ];

        $settings = $this->loadSchoolSettings();

        return view('exams.absent_list', compact('exam', 'absentStudents', 'stats', 'classes', 'rooms', 'kelas', 'ruang', 'settings'));
    }

    private function loadSchoolSettings(): array
    {
        return array_merge([
            'school_name' => 'SMAN 1 Malingping',
            'school_logo_path' => '',
            'activity_name' => 'Penilaian Sumatif Akhir Semester',
            'academic_year' => '2026/2027',
        ], \App\Models\AppSetting::allMap());
    }

    private function sortedActiveStudents()
    {
        return Student::where('is_active', true)
            ->get()
            ->sort(function (Student $a, Student $b) {
                $kelasCmp = $this->compareClassNames((string) $a->kelas, (string) $b->kelas);
                return $kelasCmp !== 0
                    ? $kelasCmp
                    : strnatcasecmp((string) $a->name, (string) $b->name);
            })
            ->values();
    }

    private function compareClassNames(string $a, string $b): int
    {
        $parse = function (string $kelas): array {
            $trimmed = trim($kelas);
            if (preg_match('/^(XII|XI|X|\d+)\b[\s-]*(.*)$/i', $trimmed, $m)) {
                $prefix = strtoupper($m[1]);
                $grade = match ($prefix) {
                    'X' => 10,
                    'XI' => 11,
                    'XII' => 12,
                    default => (int) $prefix,
                };

                return [$grade, trim($m[2])];
            }

            return [999, $trimmed];
        };

        [$gradeA, $restA] = $parse($a);
        [$gradeB, $restB] = $parse($b);

        if ($gradeA !== $gradeB) {
            return $gradeA <=> $gradeB;
        }

        return strnatcasecmp($restA, $restB);
    }

    private function authorizeExamAccess(Request $request, Exam $exam): void
    {
        $user = $request->user();
        if ($user->isGuru()) {
            $isOwner = $exam->created_by === $user->id || $exam->questionBank?->teacher_id === $user->id;
            if (! $isOwner) {
                abort(403, 'Anda tidak memiliki akses ke ujian ini.');
            }
        }
    }
}
