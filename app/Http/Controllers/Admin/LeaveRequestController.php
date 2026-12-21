<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\LeaveRequestStatusUpdate;
use App\Models\Department;
use App\Models\DocumentExportVerification;
use App\Models\Dtr;
use App\Models\DtrDeficit;
use App\Models\LeaveBalance;
use App\Support\DocumentExportPdfBranding;
use App\Support\LeaveRequestReasonRequirement;
use App\Support\RequestApprovalNotifier;
use App\Support\LeaveRequestSignatoryAssets;
use App\Support\LeaveRequestSignatorySettings;
use App\Support\WorkFromHomeQuota;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestLog;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ClickUpTasksUrlsOnly;
use App\Services\LeaveRequestStaleResubmissionService;
use App\Services\MailConfigService;
use App\Support\FileStreamResponse;
use App\Support\StudentMeritNoticeSettings;
use App\Support\StudentMeritRulesNotice;
use App\Support\StudentViolationCounter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LeaveRequestController extends Controller
{
    /** Max inclusive days processed per leave request when syncing DTR (prevents memory exhaustion). */
    private const MAX_LEAVE_DTR_DAYS_PER_REQUEST = 366;

    /**
     * Display a listing of all leave requests.
     */
    public function index(Request $request)
    {
        $this->reconcilePendingAdditionalTimeRollbacks();

        $user = $this->requireAuthUser();
        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $query = $this->buildEmployeeLeaveRequestsQuery($request, $user)->with([
            'user',
            'reviewer',
            'approvedBy.performer',
            'rejectedBy.performer',
            'resubmissionRequestedBy.performer',
            'logs' => fn ($q) => $q->where('action', 'filed_by_admin')->latest('id')->limit(1),
        ]);

        $leaveRequests = $query->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->appends($request->query());

        // Statistics - only for employees (apply department restrictions)
        $baseQuery = LeaveRequest::whereHas('user', function ($q) {
            $q->where('role', 'employee');
        });

        // Apply department restrictions to stats
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $baseQuery->whereHas('user', function ($q) use ($allowedDepartmentIds) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                });
            }
        }

        if ($request->has('department_id') && $request->department_id) {
            $selectedDeptId = $request->department_id;
            if ($user->canManageDepartment($selectedDeptId)) {
                $baseQuery->whereHas('user', function ($q) use ($selectedDeptId) {
                    $q->where('department_id', $selectedDeptId);
                });
            }
        }
        if ($request->has('employee') && $request->employee) {
            $baseQuery->where('user_id', $request->employee);
        }
        if ($request->has('type') && $request->type) {
            $type = (string) $request->type;
            if (! $user->isHr() || LeaveRequest::isHrViewableType($type)) {
                $baseQuery->where('type', $type);
            }
        }
        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search)
                        ->orWhere('user_id', (int) $search);
                }

                $q->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $this->applyEmployeeLeaveRequestDateRangeFilter($baseQuery, $request);

        $this->applyHrLeaveTypeScope($baseQuery, $user);

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'for_more_verification' => (clone $baseQuery)->where('status', 'for_more_verification')->count(),
        ];

        // Get employees for filter dropdown (respecting department restrictions)
        $employeesQuery = \App\Models\User::where('role', 'employee')
            ->where('is_active', true);

        // Apply department restrictions to employee list
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $employeesQuery->whereIn('department_id', $allowedDepartmentIds);
            }
        }

        $employees = $employeesQuery->orderBy('name')->get();

        // Get departments for filter dropdown (only departments user can manage)
        $departmentsQuery = Department::active();

        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $departmentsQuery->whereIn('id', $allowedDepartmentIds);
            }
        }

        $departments = $departmentsQuery->orderBy('name')->get();

        return view('admin.leave-requests.index', compact('leaveRequests', 'stats', 'employees', 'departments', 'search', 'perPage'))
            ->with('hrLeaveTypesOnly', $user->isHr());
    }

    public function exportApprovedCsv(Request $request): StreamedResponse
    {
        $user = $this->requireAuthUser();
        $leaveRequests = $this->approvedEmployeeLeaveRequestsForExport($request, $user);
        $balanceContext = $this->buildEmployeeLeaveExportBalanceContext($leaveRequests);
        $exportRows = $this->buildEmployeeLeaveExportSummaryRows($leaveRequests, $balanceContext);
        $exportMeta = $this->leaveRequestExportMeta($request);
        $filename = 'employee_leave_requests_approved_'.now()->format('Y-m-d_His').'.csv';

        return new StreamedResponse(function () use ($exportRows, $exportMeta) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Approved Sick & Vacation Leave Requests']);
            fputcsv($out, ['Generated', now()->format('M d, Y h:i A')]);
            fputcsv($out, ['Employees', $exportRows->count()]);
            fputcsv($out, ['Types', $exportMeta['types'] ?? 'Sick Leave & Vacation Leave']);
            if (! empty($exportMeta['department'])) {
                fputcsv($out, ['Department', $exportMeta['department']]);
            }
            if (! empty($exportMeta['employee'])) {
                fputcsv($out, ['Employee', $exportMeta['employee']]);
            }
            if (! empty($exportMeta['date_from'])) {
                fputcsv($out, ['Date From', $exportMeta['date_from']]);
            }
            if (! empty($exportMeta['date_to'])) {
                fputcsv($out, ['Date To', $exportMeta['date_to']]);
            }
            if (! empty($exportMeta['search'])) {
                fputcsv($out, ['Search', $exportMeta['search']]);
            }
            fputcsv($out, []);
            fputcsv($out, [
                'No.',
                'Employee',
                'Email',
                'Department',
                'Approved Requests',
                'Days Accumulated',
                'Available Balance',
            ]);

            foreach ($exportRows as $index => $exportRow) {
                fputcsv($out, $this->employeeLeaveExportSummaryRow($exportRow, $index + 1));
            }

            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function exportApprovedPdf(Request $request)
    {
        $user = $this->requireAuthUser();
        $leaveRequests = $this->approvedEmployeeLeaveRequestsForExport($request, $user);
        $balanceContext = $this->buildEmployeeLeaveExportBalanceContext($leaveRequests);
        $exportRows = $this->buildEmployeeLeaveExportSummaryRows($leaveRequests, $balanceContext);
        $exportMeta = $this->leaveRequestExportMeta($request);
        $includeVerificationQr = $request->boolean('with_qr');
        $verification = null;
        $verificationQrDataUri = '';
        $verificationQrSvg = '';

        if ($includeVerificationQr) {
            $verification = DocumentExportVerification::createForExport(
                'employee_leave_requests_approved',
                $user,
                [
                    'record_count' => $exportRows->count(),
                    'filters' => array_filter([
                        'type' => $exportMeta['types'] ?? null,
                        'department' => $exportMeta['department'] ?? null,
                        'employee' => $exportMeta['employee'] ?? null,
                        'search' => $exportMeta['search'] ?? null,
                        'date_range' => $exportMeta['date_range'] ?? null,
                        'date_from' => $exportMeta['date_from'] ?? null,
                        'date_to' => $exportMeta['date_to'] ?? null,
                    ]),
                ]
            );
            \Illuminate\Support\Facades\URL::forceRootUrl($request->getSchemeAndHttpHost());
            $verificationUrl = $verification->verificationUrl();
            $verificationQrDataUri = DocumentExportPdfBranding::qrCodeDataUri($verificationUrl);
            $verificationQrSvg = $verificationQrDataUri === ''
                ? DocumentExportPdfBranding::qrCodeSvg($verificationUrl)
                : '';
        }

        $branding = DocumentExportPdfBranding::forPdf();

        $pdf = Pdf::loadView('admin.leave-requests.export-pdf', [
            'exportRows' => $exportRows,
            'totalApprovedRequests' => $leaveRequests->count(),
            'totalDaysAccumulated' => $exportRows->sum('days_accumulated'),
            'exportMeta' => $exportMeta,
            'branding' => $branding,
            'includeVerificationQr' => $includeVerificationQr,
            'verification' => $verification,
            'verificationQrDataUri' => $verificationQrDataUri,
            'verificationQrSvg' => $verificationQrSvg,
        ])->setPaper('a4', 'landscape');

        $filename = 'employee_leave_requests_approved_'.now()->format('Y-m-d_His').'.pdf';

        return $pdf->stream($filename);
    }

    /**
     * @param  object{user_id: int, user: ?User, approved_request_count: int, days_accumulated: int, available_balance: string}  $exportRow
     * @return list<string|int|null>
     */
    private function employeeLeaveExportSummaryRow(object $exportRow, int $rowNumber): array
    {
        return [
            $rowNumber,
            $exportRow->user?->name ?? '',
            $exportRow->user?->email ?? '',
            $exportRow->user?->department?->name ?? '',
            $exportRow->approved_request_count,
            $exportRow->days_accumulated,
            $exportRow->available_balance,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, LeaveRequest>|\Illuminate\Database\Eloquent\Collection<int, LeaveRequest>  $leaveRequests
     * @return \Illuminate\Support\Collection<int, object{user_id: int, user: ?User, approved_request_count: int, days_accumulated: int, available_balance: string}>
     */
    private function buildEmployeeLeaveExportSummaryRows($leaveRequests, array $balanceContext)
    {
        return $leaveRequests
            ->groupBy('user_id')
            ->map(function ($requests, $userId) use ($balanceContext) {
                $first = $requests->first();

                return (object) [
                    'user_id' => (int) $userId,
                    'user' => $first?->user,
                    'approved_request_count' => $requests->count(),
                    'days_accumulated' => $requests->sum(
                        fn (LeaveRequest $request) => $this->leaveRequestInclusiveDayCount($request)
                    ),
                    'available_balance' => $this->leaveCreditsBalanceLabelForExport((int) $userId, $balanceContext),
                ];
            })
            ->sortBy(fn (object $row) => strtolower((string) ($row->user?->name ?? '')))
            ->values();
    }

    private function leaveCreditsBalanceLabelForExport(int $userId, array $balanceContext): string
    {
        $leaveCredits = $balanceContext['leave_credits'][$userId] ?? null;
        if ($leaveCredits === null) {
            return '';
        }

        return sprintf(
            '%s / %s days',
            rtrim(rtrim(number_format($leaveCredits['remaining'], 2, '.', ''), '0'), '.'),
            rtrim(rtrim(number_format($leaveCredits['allowance'], 2, '.', ''), '0'), '.')
        );
    }

    /**
     * Preload per-employee leave credit and overtime balances for export rows.
     *
     * @param  \Illuminate\Support\Collection<int, LeaveRequest>|\Illuminate\Database\Eloquent\Collection<int, LeaveRequest>  $leaveRequests
     * @return array{leave_credits: array<int, array{remaining: float, allowance: float}>, overtime: array<int, string>}
     */
    private function buildEmployeeLeaveExportBalanceContext($leaveRequests): array
    {
        $userIds = $leaveRequests->pluck('user_id')->unique()->filter()->values();
        if ($userIds->isEmpty()) {
            return ['leave_credits' => [], 'overtime' => []];
        }

        $currentYear = now()->year;
        $defaultVacation = (float) Setting::get('default_vacation_balance', 15);
        $defaultSick = (float) Setting::get('default_sick_leave_balance', 10);
        $today = Carbon::today();

        $usedLeaveByUser = [];
        $approvedLeaveCreditRequests = LeaveRequest::whereIn('user_id', $userIds)
            ->whereIn('type', ['leave', 'vacation_leave', 'sick_leave', 'leave_credits_convert_to_cash'])
            ->where('status', 'approved')
            ->chargedToLeaveCreditYear((int) $currentYear)
            ->get(['id', 'user_id', 'start_date', 'end_date', 'type', 'reason']);

        foreach ($approvedLeaveCreditRequests as $leaveCreditRequest) {
            $usedLeaveByUser[$leaveCreditRequest->user_id] = ($usedLeaveByUser[$leaveCreditRequest->user_id] ?? 0)
                + min(
                    $this->leaveRequestInclusiveDayCount($leaveCreditRequest),
                    self::MAX_LEAVE_DTR_DAYS_PER_REQUEST
                );
        }

        $overtimeLeaveMinutesByUser = [];
        $approvedOvertimeRequests = LeaveRequest::whereIn('user_id', $userIds)
            ->where('type', 'overtime')
            ->where('status', 'approved')
            ->countedInOvertimeBalance($today)
            ->get(['user_id', 'reason']);

        foreach ($approvedOvertimeRequests as $overtimeRequest) {
            $raw = (string) ($overtimeRequest->reason ?? '');
            if (preg_match('/Total Overtime Hours:\s*([0-9]{2}:[0-9]{2})/', $raw, $matches)) {
                [$hours, $minutes] = array_map('intval', explode(':', $matches[1]));
                $overtimeLeaveMinutesByUser[$overtimeRequest->user_id] = ($overtimeLeaveMinutesByUser[$overtimeRequest->user_id] ?? 0)
                    + ($hours * 60 + $minutes);
            }
        }

        $offsetMinutesByUser = [];
        $approvedOffsetRequests = LeaveRequest::whereIn('user_id', $userIds)
            ->where('type', 'offset')
            ->where('status', 'approved')
            ->get(['user_id', 'reason', 'start_date', 'end_date']);

        foreach ($approvedOffsetRequests as $offsetRequest) {
            $raw = (string) ($offsetRequest->reason ?? '');
            if (preg_match('/Hours to Deduct:\s*([0-9]{2}):([0-9]{2})/', $raw, $matches)) {
                $offsetMinutes = ((int) $matches[1]) * 60 + ((int) $matches[2]);
            } else {
                $offsetMinutes = (int) round($this->leaveRequestInclusiveDayCount($offsetRequest) * 8 * 60);
            }

            $offsetMinutesByUser[$offsetRequest->user_id] = ($offsetMinutesByUser[$offsetRequest->user_id] ?? 0) + $offsetMinutes;
        }

        $leaveCreditsByUser = [];
        $overtimeByUser = [];

        foreach ($userIds as $userId) {
            $leaveBalance = LeaveBalance::firstOrCreateWithCarryover(
                (int) $userId,
                (int) $currentYear,
                (float) $defaultVacation,
                (float) $defaultSick
            );

            $allowance = (float) $leaveBalance->vacation_allowance + (float) $leaveBalance->sick_allowance;
            $used = (float) ($usedLeaveByUser[$userId] ?? 0);

            $leaveCreditsByUser[$userId] = [
                'remaining' => max($allowance - $used, 0),
                'allowance' => $allowance,
            ];

            $overtimeMinutes = (int) ($overtimeLeaveMinutesByUser[$userId] ?? 0)
                - (int) ($offsetMinutesByUser[$userId] ?? 0);
            $overtimeSign = $overtimeMinutes < 0 ? '-' : '';
            $overtimeAbs = abs($overtimeMinutes);
            $overtimeByUser[$userId] = $overtimeSign.sprintf(
                '%02d:%02d',
                intdiv($overtimeAbs, 60),
                $overtimeAbs % 60
            );
        }

        return [
            'leave_credits' => $leaveCreditsByUser,
            'overtime' => $overtimeByUser,
        ];
    }

    /**
     * Human-readable available balance for an export row (current balance at export time).
     */
    private function availableLeaveBalanceLabelForExport(LeaveRequest $leaveRequest, array $balanceContext): string
    {
        $userId = (int) $leaveRequest->user_id;
        $type = (string) $leaveRequest->type;

        if (in_array($type, ['leave', 'vacation_leave', 'sick_leave', 'leave_credits_convert_to_cash'], true)) {
            $leaveCredits = $balanceContext['leave_credits'][$userId] ?? null;
            if ($leaveCredits === null) {
                return '';
            }

            return sprintf(
                '%s / %s days',
                rtrim(rtrim(number_format($leaveCredits['remaining'], 2, '.', ''), '0'), '.'),
                rtrim(rtrim(number_format($leaveCredits['allowance'], 2, '.', ''), '0'), '.')
            );
        }

        if ($type === 'work_from_home') {
            $wfhBalance = WorkFromHomeQuota::balanceForMonth($userId, $leaveRequest->start_date?->copy());

            return sprintf(
                '%s / %s days (%s)',
                rtrim(rtrim(number_format($wfhBalance['remaining'], 2, '.', ''), '0'), '.'),
                $wfhBalance['allowance'],
                $wfhBalance['month_label']
            );
        }

        if (in_array($type, ['offset', 'overtime'], true)) {
            $overtime = $balanceContext['overtime'][$userId] ?? '00:00';

            return $overtime.' hours';
        }

        return '—';
    }

    /**
     * @return array<string, mixed>
     */
    private function leaveRequestExportMeta(Request $request): array
    {
        $type = trim((string) $request->input('type', ''));
        $search = trim((string) $request->input('search', ''));
        $departmentId = $request->input('department_id');
        $employeeId = $request->input('employee');

        $departmentName = null;
        if ($departmentId) {
            $departmentName = Department::query()->whereKey($departmentId)->value('name');
        }

        $employeeName = null;
        if ($employeeId) {
            $employeeName = User::query()->whereKey($employeeId)->value('name');
        }

        $typesLabel = 'Sick Leave & Vacation Leave';
        if ($type === 'sick_leave') {
            $typesLabel = LeaveRequest::labelForType('sick_leave');
        } elseif ($type === 'vacation_leave') {
            $typesLabel = LeaveRequest::labelForType('vacation_leave');
        }

        return [
            'types' => $typesLabel,
            'search' => $search !== '' ? $search : null,
            'department' => $departmentName,
            'employee' => $employeeName,
            'date_from' => $this->leaveRequestExportDateLabel($request->input('date_from')),
            'date_to' => $this->leaveRequestExportDateLabel($request->input('date_to')),
            'date_range' => $this->leaveRequestExportDateRangeLabel($request),
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, LeaveRequest>
     */
    private function approvedEmployeeLeaveRequestsForExport(Request $request, User $user)
    {
        $query = $this->buildEmployeeLeaveRequestsQuery($request, $user, 'approved')
            ->whereIn('type', ['sick_leave', 'vacation_leave']);

        $type = trim((string) $request->input('type', ''));
        if (in_array($type, ['sick_leave', 'vacation_leave'], true)) {
            $query->where('type', $type);
        }

        return $query
            ->with(['user.department'])
            ->orderBy('start_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    private function buildEmployeeLeaveRequestsQuery(Request $request, User $user, ?string $forceStatus = null): Builder
    {
        $search = trim((string) $request->input('search', ''));

        $query = LeaveRequest::query()
            ->whereHas('user', function ($q) {
                $q->where('role', 'employee');
            });

        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $query->whereHas('user', function ($q) use ($allowedDepartmentIds) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                });
            }
        }

        if ($forceStatus !== null) {
            $query->where('status', $forceStatus);
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('type')) {
            $type = (string) $request->type;
            if (! $user->isHr() || LeaveRequest::isHrViewableType($type)) {
                $query->where('type', $type);
            }
        }

        $this->applyHrLeaveTypeScope($query, $user);

        if ($request->filled('department_id')) {
            $selectedDeptId = $request->department_id;
            if ($user->canManageDepartment($selectedDeptId)) {
                $query->whereHas('user', function ($q) use ($selectedDeptId) {
                    $q->where('department_id', $selectedDeptId);
                });
            }
        }

        if ($request->filled('employee')) {
            $query->where('user_id', $request->employee);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search)
                        ->orWhere('user_id', (int) $search);
                }

                $q->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $this->applyEmployeeLeaveRequestDateRangeFilter($query, $request);

        return $query;
    }

    private function applyEmployeeLeaveRequestDateRangeFilter(Builder $query, Request $request): void
    {
        $dateFrom = $this->parseLeaveFilterDate($request->input('date_from'));
        $dateTo = $this->parseLeaveFilterDate($request->input('date_to'));

        if ($dateFrom === null && $dateTo === null) {
            return;
        }

        if ($dateFrom !== null && $dateTo !== null && $dateTo->lt($dateFrom)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $query->where(function (Builder $outer) use ($dateFrom, $dateTo) {
            if ($dateFrom !== null && $dateTo !== null) {
                $outer->where(function (Builder $q) use ($dateFrom, $dateTo) {
                    $q->whereDate('start_date', '<=', $dateTo->toDateString())
                        ->where(function (Builder $q) use ($dateFrom) {
                            $q->whereDate('end_date', '>=', $dateFrom->toDateString())
                                ->orWhere(function (Builder $q) use ($dateFrom) {
                                    $q->whereNull('end_date')
                                        ->whereDate('start_date', '>=', $dateFrom->toDateString());
                                });
                        });
                });

                return;
            }

            if ($dateFrom !== null) {
                $outer->where(function (Builder $q) use ($dateFrom) {
                    $q->whereDate('end_date', '>=', $dateFrom->toDateString())
                        ->orWhere(function (Builder $q) use ($dateFrom) {
                            $q->whereNull('end_date')
                                ->whereDate('start_date', '>=', $dateFrom->toDateString());
                        });
                });
            }

            if ($dateTo !== null) {
                $outer->whereDate('start_date', '<=', $dateTo->toDateString());
            }
        });
    }

    private function parseLeaveFilterDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function leaveRequestExportDateLabel(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->format('M d, Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function leaveRequestExportDateRangeLabel(Request $request): ?string
    {
        $from = $this->leaveRequestExportDateLabel($request->input('date_from'));
        $to = $this->leaveRequestExportDateLabel($request->input('date_to'));

        if ($from === null && $to === null) {
            return null;
        }

        if ($from !== null && $to !== null) {
            return $from.' - '.$to;
        }

        if ($from !== null) {
            return 'From '.$from;
        }

        return 'Through '.$to;
    }

    /**
     * Display the specified leave request.
     */
    public function show(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $leaveRequest->load(['user.department', 'reviewer', 'dtrTimeRequest', 'logs.performer']);
        $isTeacherFiledExcused = $leaveRequest->wasFiledByTeacher();
        $teacherExcusedBatchmates = LeaveRequest::siblingsInTeacherExcusedFiling($leaveRequest);
        $backLink = $this->adminLeaveRequestBackLink($request, $leaveRequest);

        $user = $leaveRequest->user;
        $balances = null;
        $overtimeFormatted = null;
        $studentTime = null;
        $hasNegativeBalance = false;

        if ($user->role === 'employee') {
            // Compute current-year leave balances and overtime for this employee
            $currentYear = now()->year;
            $months = $user->overtime_months_credited ?? 12;

            if ($months === 12) {
                $fromDate = now()->copy()->startOfYear();
            } else {
                $fromDate = now()->copy()->subMonths($months)->startOfDay();
            }

            $defaultVacation = (float) \App\Models\Setting::get('default_vacation_balance', 15);
            $defaultSick = (float) \App\Models\Setting::get('default_sick_leave_balance', 10);

            $leaveBalance = \App\Models\LeaveBalance::firstOrCreateWithCarryover(
                (int) $user->id,
                (int) $currentYear,
                (float) $defaultVacation,
                (float) $defaultSick
            );

            $usedVacation = $this->sumApprovedLeaveDaysForUser($user->id, 'vacation_leave', $currentYear);
            $usedSick = $this->sumApprovedLeaveDaysForUser($user->id, 'sick_leave', $currentYear);
            $usedLeaveCredits = $this->sumApprovedLeaveDaysForUser(
                $user->id,
                ['leave', 'vacation_leave', 'sick_leave', 'leave_credits_convert_to_cash'],
                $currentYear
            );

            $combinedAllowance = (float) $leaveBalance->vacation_allowance + (float) $leaveBalance->sick_allowance;
            $leaveCreditsRemaining = $combinedAllowance - $usedLeaveCredits;

            // Only exclude a pending WFH request from the balance preview; approved requests must count as used.
            $excludeWfhRequestId = ($leaveRequest->type === 'work_from_home' && ! $leaveRequest->isApproved())
                ? (int) $leaveRequest->id
                : null;

            $wfhBalance = WorkFromHomeQuota::balanceForMonth(
                (int) $user->id,
                $leaveRequest->start_date?->copy(),
                $excludeWfhRequestId
            );

            $balances = [
                'vacation' => [
                    'allowance' => (float) $leaveBalance->vacation_allowance,
                    'used' => $usedVacation,
                    'remaining' => max((float) $leaveBalance->vacation_allowance - $usedVacation, 0),
                ],
                'sick' => [
                    'allowance' => (float) $leaveBalance->sick_allowance,
                    'used' => $usedSick,
                    'remaining' => max((float) $leaveBalance->sick_allowance - $usedSick, 0),
                ],
                'leave' => [
                    'allowance' => $combinedAllowance,
                    'used' => $usedLeaveCredits,
                    'remaining' => $leaveCreditsRemaining,
                ],
                'work_from_home' => $wfhBalance,
            ];

            // Establish current date for completed-week checks
            $today = Carbon::today();

            // Overtime balance is based on approved overtime requests
            // minus approved offset requests (using "Hours to Deduct" from the reason field).
            $totalOvertimeHours = 0;

            // Get approved overtime leave requests for completed weeks only (count all, window only for expiration)
            $approvedOvertimeRequests = LeaveRequest::where('user_id', $user->id)
                ->where('type', 'overtime')
                ->where('status', 'approved')
                ->countedInOvertimeBalance($today)
                ->get();

            $overtimeFromLeavesMinutes = 0;
            foreach ($approvedOvertimeRequests as $otRequest) {
                $raw = $otRequest->reason ?? '';
                if (preg_match('/Total Overtime Hours:\s*([0-9]{2}:[0-9]{2})/', $raw, $m)) {
                    [$h, $mPart] = array_map('intval', explode(':', $m[1]));
                    $overtimeFromLeavesMinutes += $h * 60 + $mPart;
                }
            }

            // Get approved offset leave requests that should deduct from overtime balance
            $approvedOffsetRequests = LeaveRequest::where('user_id', $user->id)
                ->where('type', 'offset')
                ->where('status', 'approved')
                ->get();

            $offsetMinutes = 0;
            foreach ($approvedOffsetRequests as $offsetRequest) {
                $raw = $offsetRequest->reason ?? '';
                // Parse "Hours to Deduct: HH:MM" from reason (same pattern used in DTR controller)
                if (preg_match('/Hours to Deduct:\s*([0-9]{2}):([0-9]{2})/', $raw, $m)) {
                    $offsetMinutes += (int) $m[1] * 60 + (int) $m[2];
                } else {
                    // Fallback: use days * 8 hours if no explicit HH:MM pattern is present
                    $offsetMinutes += (int) round(($offsetRequest->days * 8) * 60);
                }
            }

            // Net overtime hours = earned overtime - approved offsets (can be negative)
            $totalOvertimeHours = ($overtimeFromLeavesMinutes - $offsetMinutes) / 60;

            // Build set of weeks where overtime was earned (only from approved overtime leave requests)
            $overtimeWeekKeys = [];
            foreach ($approvedOvertimeRequests as $otRequest) {
                $weekStart = $otRequest->start_date->copy()->startOfWeek()->toDateString();
                $overtimeWeekKeys[$weekStart] = true;
            }

            // Format overtime balance (can be negative)
            $absOvertimeMinutes = (int) round(abs($totalOvertimeHours) * 60);
            $overtimeHoursPart = intdiv($absOvertimeMinutes, 60);
            $overtimeMinutesPart = $absOvertimeMinutes % 60;
            $overtimeFormatted = sprintf('%02d:%02d', $overtimeHoursPart, $overtimeMinutesPart);

            // Check if this is an offset request and if the duration exceeds overtime balance
            $hasNegativeBalance = false;
            if ($leaveRequest->type === 'offset' && $leaveRequest->isPending()) {
                // Calculate offset hours needed from "Hours to Deduct" if present, otherwise days * 8.
                $offsetHoursNeeded = $leaveRequest->days * 8;
                $raw = $leaveRequest->reason ?? '';
                if (preg_match('/Hours to Deduct:\s*([0-9]{2}):([0-9]{2})/', $raw, $m)) {
                    $offsetHoursNeeded = (int) $m[1] + ((int) $m[2] / 60);
                }

                // Check if offset hours needed exceeds current overtime balance
                // If yes, approving will result in negative balance
                $hasNegativeBalance = $offsetHoursNeeded > $totalOvertimeHours;
            }

            $balances['approve_impact'] = $this->employeeApproveBalanceImpact($leaveRequest, $balances);
        } elseif ($user->role === 'student') {
            // Student: show total DTR time vs required time set by admin
            $requiredHours = (float) ($user->required_training_hours ?? 0);

            // Sum all DTR total_hours for this student
            $totalDtrHours = \App\Models\Dtr::where('user_id', $user->id)->sum('total_hours');

            // Remaining balance time = Time need - Total Time from DTR (can be negative)
            $remainingHours = $requiredHours - $totalDtrHours;

            $formatHours = function ($decimal) {
                $sign = $decimal < 0 ? '-' : '';
                $minutes = (int) round(abs($decimal) * 60);
                $h = intdiv($minutes, 60);
                $m = $minutes % 60;

                return $sign.sprintf('%02d:%02d', $h, $m);
            };

            $studentTime = \App\Support\StudentTrainingEstimate::withEstimatedEndDate($user, [
                'required_hours' => $requiredHours,
                'required_hours_formatted' => $requiredHours > 0 ? $formatHours($requiredHours) : null,
                'total_dtr_hours' => $totalDtrHours,
                'total_dtr_hours_formatted' => $formatHours($totalDtrHours),
                'remaining_hours' => $remainingHours,
                'remaining_hours_formatted' => $requiredHours > 0 ? $formatHours($remainingHours) : null,
                'merits' => $this->studentMeritSummaryForLeaveShow($user, $leaveRequest),
            ], $totalDtrHours);
        }

        $letterContext = LeaveRequestSignatorySettings::letterContext($leaveRequest->user);
        $signatories = $letterContext['signatories'];
        $letterAddressee = $letterContext['letter_addressee'];

        // Load recent activity only (avoid loading unbounded log history into memory)
        $leaveRequest->load([
            'logs' => fn ($q) => $q->with('performer')->orderByDesc('created_at')->limit(200),
        ]);

        $leaveTypeOptions = collect(LeaveRequest::adminSelectableTypesForRole($user->role))
            ->map(fn (string $type) => [
                'value' => $type,
                'label' => LeaveRequest::labelForType($type),
            ])
            ->all();

        $authUser = $this->authUser();

        if ($authUser?->isHr()) {
            $leaveTypeOptions = array_values(array_filter(
                $leaveTypeOptions,
                fn (array $option) => LeaveRequest::isHrViewableType($option['value'])
            ));
        }

        $canEditLeaveRequestDetails = $authUser !== null
            && $this->userCanManageLeaveRequest($leaveRequest, $authUser);

        return view('admin.leave-requests.show', compact(
            'leaveRequest',
            'balances',
            'overtimeFormatted',
            'signatories',
            'letterAddressee',
            'studentTime',
            'hasNegativeBalance',
            'leaveTypeOptions',
            'canEditLeaveRequestDetails',
            'isTeacherFiledExcused',
            'backLink',
            'teacherExcusedBatchmates'
        ));
    }

    public function viewSupportingDocument(LeaveRequest $leaveRequest, int $index)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $path = $leaveRequest->supportingDocumentPathAt($index);
        if ($path === null) {
            abort(404, 'Supporting document not found.');
        }

        return FileStreamResponse::inlinePath($path, basename($path));
    }

    public function showPdf(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $leaveRequest->load(['user.department', 'reviewer']);

        $letterContext = LeaveRequestSignatorySettings::letterContext($leaveRequest->user);
        $signatories = $letterContext['signatories'];
        $letterAddressee = $letterContext['letter_addressee'];
        $signatoryAssets = LeaveRequestSignatoryAssets::forLeaveRequest($leaveRequest);

        $pdf = Pdf::loadView('admin.leave-requests.show-pdf', [
            'leaveRequest' => $leaveRequest,
            'signatories' => $signatories,
            'letterAddressee' => $letterAddressee,
            'signatoryAssets' => $signatoryAssets,
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', true)
            ->setOption('dpi', 120);

        $requesterName = Str::slug($leaveRequest->user?->name ?? 'employee');
        $filename = 'leave_request_'.$leaveRequest->id.'_'.$requesterName.'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Change the request type from the admin details page.
     */
    public function updateType(Request $request, LeaveRequest $leaveRequest)
    {
        $leaveRequest->load('user');
        $this->assertCanManageLeaveRequestSubject($leaveRequest);

        if ($leaveRequest->wasFiledByTeacher()) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['type' => 'Request type cannot be changed for Official Excused (teacher-filed) requests.']);
        }

        $allowedTypes = LeaveRequest::adminSelectableTypesForRole($leaveRequest->user->role);
        $authUser = $this->requireAuthUser();
        if ($authUser->isHr()) {
            $allowedTypes = array_values(array_intersect($allowedTypes, LeaveRequest::hrViewableTypes()));
        }

        $validated = $request->validate([
            'type' => ['required', Rule::in($allowedTypes)],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $newType = $validated['type'];
        $oldType = $leaveRequest->type;

        if ($oldType === $newType) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('info', 'Request type is already set to '.LeaveRequest::labelForType($newType).'.');
        }

        $wasApproved = $leaveRequest->status === 'approved';
        $isStudentAbsentExcusedCorrection = $leaveRequest->user?->role === 'student'
            && ! $leaveRequest->wasFiledByTeacher()
            && in_array($oldType, ['absent', 'excused'], true)
            && in_array($newType, ['absent', 'excused'], true);

        if ($wasApproved && ! $isStudentAbsentExcusedCorrection) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['type' => 'Unable to update request type for an approved request.']);
        }

        try {
            $leaveRequest->update(['type' => $newType]);
        } catch (\Illuminate\Database\QueryException $e) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['type' => 'Unable to save the selected request type. Please choose another type or contact support.'])
                ->withInput();
        }

        $logNotes = trim((string) ($validated['admin_notes'] ?? ''));
        if ($logNotes === '') {
            $logNotes = sprintf(
                'Changed from %s to %s.',
                LeaveRequest::labelForType($oldType),
                LeaveRequest::labelForType($newType)
            );
        }

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'type_changed',
            'status_before' => $leaveRequest->status,
            'status_after' => $leaveRequest->status,
            'notes' => $logNotes,
            'performed_by' => Auth::id(),
            'changes' => [
                'type' => [
                    'from' => $oldType,
                    'to' => $newType,
                ],
            ],
        ]);

        if ($leaveRequest->user?->role === 'student') {
            StudentMeritRulesNotice::syncForStudent($leaveRequest->user);
        }

        $message = 'Request type updated to '.LeaveRequest::labelForType($newType).'.';
        if ($wasApproved && $isStudentAbsentExcusedCorrection) {
            $message .= $newType === 'excused'
                ? ' This request no longer counts toward absence merits.'
                : ' This request counts toward absence merits again.';
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', $message);
    }

    /**
     * Change start/end dates from the admin details page (any date, including past).
     */
    public function updateDates(Request $request, LeaveRequest $leaveRequest)
    {
        $leaveRequest->load('user');
        $this->assertCanManageLeaveRequestSubject($leaveRequest);

        if ($leaveRequest->status === 'approved') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['start_date' => 'Unable to update dates for an approved request.']);
        }

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $newStart = Carbon::parse($validated['start_date'])->startOfDay();
        $newEnd = ! empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])->startOfDay()
            : $newStart->copy();

        if (! $leaveRequest->start_date) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['start_date' => 'This request has no start date on file. Set dates via edit or resubmission flow first.'])
                ->withInput();
        }

        $oldStart = $leaveRequest->start_date->copy()->startOfDay();
        $oldEnd = ($leaveRequest->end_date ?? $leaveRequest->start_date)->copy()->startOfDay();

        if ($oldStart->toDateString() === $newStart->toDateString()
            && $oldEnd->toDateString() === $newEnd->toDateString()) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('info', 'Dates are already set to the selected range.');
        }

        $wasApproved = $leaveRequest->status === 'approved';
        $newDayCount = (int) $newStart->diffInDays($newEnd) + 1;

        if ($wasApproved && $newDayCount > self::MAX_LEAVE_DTR_DAYS_PER_REQUEST) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors([
                    'end_date' => 'The new date range spans more than '.self::MAX_LEAVE_DTR_DAYS_PER_REQUEST.' days. Shorten the range before updating an approved request.',
                ])
                ->withInput();
        }

        if ($wasApproved) {
            $this->revertApprovedCreditOnResubmission($leaveRequest, true);
        }

        $leaveRequest->update([
            'start_date' => $newStart->toDateString(),
            'end_date' => $newEnd->toDateString(),
        ]);
        $leaveRequest->refresh();

        if ($wasApproved) {
            $this->applyApprovedCreditsForType($leaveRequest);
        }

        $logNotes = trim((string) ($validated['admin_notes'] ?? ''));
        if ($logNotes === '') {
            $logNotes = sprintf(
                'Changed dates from %s – %s to %s – %s.',
                $this->formatLeaveDateForAdminLog($oldStart),
                $this->formatLeaveDateForAdminLog($oldEnd),
                $this->formatLeaveDateForAdminLog($newStart),
                $this->formatLeaveDateForAdminLog($newEnd)
            );
        }

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'dates_changed',
            'status_before' => $leaveRequest->status,
            'status_after' => $leaveRequest->status,
            'notes' => $logNotes,
            'performed_by' => Auth::id(),
            'changes' => [
                'start_date' => [
                    'from' => $oldStart->toDateString(),
                    'to' => $newStart->toDateString(),
                ],
                'end_date' => [
                    'from' => $oldEnd->toDateString(),
                    'to' => $newEnd->toDateString(),
                ],
            ],
        ]);

        $message = 'Request dates updated to '
            .$this->formatLeaveDateForAdminLog($newStart)
            .' – '
            .$this->formatLeaveDateForAdminLog($newEnd)
            .'.';
        if ($wasApproved) {
            $message .= ' DTR credits were adjusted for the new date range.';
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', $message);
    }

    /**
     * Adjust total overtime hours on an employee overtime leave request.
     */
    public function updateOvertimeHours(Request $request, LeaveRequest $leaveRequest)
    {
        $leaveRequest->load('user');
        $this->assertCanManageLeaveRequestSubject($leaveRequest);

        if ($leaveRequest->type !== 'overtime') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['overtime_hours' => 'Only overtime requests can have overtime hours adjusted.']);
        }

        if (! in_array($leaveRequest->status, ['pending', 'approved'], true)) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['overtime_hours' => 'Overtime hours can only be adjusted on pending or approved requests.']);
        }

        $validated = $request->validate([
            'overtime_hours' => ['required', 'date_format:H:i'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        [$hours, $minutes] = array_map('intval', explode(':', $validated['overtime_hours']));
        $newFormatted = sprintf('%02d:%02d', $hours, $minutes);
        $oldFormatted = $leaveRequest->overtimeHoursFormattedFromReason();

        if ($oldFormatted === $newFormatted) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('info', 'Overtime hours are already set to '.$newFormatted.'.');
        }

        $leaveRequest->update([
            'reason' => $leaveRequest->replaceOvertimeTotalHoursInReason($newFormatted),
        ]);
        $leaveRequest->refresh();

        $logNotes = trim((string) ($validated['admin_notes'] ?? ''));
        if ($logNotes === '') {
            $logNotes = sprintf(
                'Adjusted overtime hours from %s to %s.',
                $oldFormatted ?? 'unknown',
                $newFormatted
            );
        }

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'overtime_hours_adjusted',
            'status_before' => $leaveRequest->status,
            'status_after' => $leaveRequest->status,
            'notes' => $logNotes,
            'performed_by' => Auth::id(),
            'changes' => [
                'overtime_hours' => [
                    'from' => $oldFormatted,
                    'to' => $newFormatted,
                ],
            ],
        ]);

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Overtime hours updated to '.$newFormatted.'. Employee overtime balance will reflect this change.');
    }

    /**
     * Admin: adjust offset "Hours to Deduct" (Duration) on Leave Request Details.
     * Reducing hours credits overtime back; increasing is capped to available overtime balance.
     */
    public function updateOffsetHours(Request $request, LeaveRequest $leaveRequest)
    {
        $leaveRequest->load('user');
        $this->assertCanManageLeaveRequestSubject($leaveRequest);

        if ($leaveRequest->type !== 'offset') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['offset_hours' => 'Only offset requests can have duration hours adjusted.']);
        }

        if (! in_array($leaveRequest->status, ['pending', 'approved'], true)) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['offset_hours' => 'Offset hours can only be adjusted on pending or approved requests.']);
        }

        $validated = $request->validate([
            'offset_hours' => ['required', 'regex:/^\d{1,4}:[0-5]\d$/'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (preg_match('/^(\d{1,4}):([0-5]\d)$/', trim($validated['offset_hours']), $parts) !== 1) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['offset_hours' => 'Please enter valid hours in HH:MM format (e.g., 08:00).']);
        }

        $requestedMinutes = ((int) $parts[1] * 60) + (int) $parts[2];
        if ($requestedMinutes <= 0) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['offset_hours' => 'Offset duration must be greater than 00:00.']);
        }

        $oldFormatted = $leaveRequest->offsetHoursFormattedFromReason();
        $oldHours = (float) $leaveRequest->offset_hours_needed;
        $wasApproved = $leaveRequest->status === 'approved';

        $availableHours = $this->employeeOvertimeBalanceHours((int) $leaveRequest->user_id);
        if ($wasApproved) {
            // Approved offsets are already deducted; free them back for this edit.
            $availableHours += $oldHours;
        }
        $availableHours = max(0.0, $availableHours);
        $availableMinutes = (int) round($availableHours * 60);

        $capped = false;
        $appliedMinutes = $requestedMinutes;
        if ($appliedMinutes > $availableMinutes) {
            $appliedMinutes = $availableMinutes;
            $capped = true;
        }

        if ($appliedMinutes <= 0) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors([
                    'offset_hours' => 'Insufficient overtime balance. No hours are available to apply to this offset.',
                ]);
        }

        $newFormatted = sprintf('%02d:%02d', intdiv($appliedMinutes, 60), $appliedMinutes % 60);
        $newHours = $appliedMinutes / 60.0;

        if ($oldFormatted === $newFormatted && ! $capped) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('info', 'Offset duration is already set to '.$newFormatted.'.');
        }

        if ($wasApproved && abs($oldHours - $newHours) > 0.0001) {
            $this->revertOffsetFromDtr($leaveRequest, true, false);
        }

        $leaveRequest->update([
            'reason' => $leaveRequest->replaceOffsetHoursToDeductInReason($newFormatted),
        ]);
        $leaveRequest->refresh();

        if ($wasApproved && abs($oldHours - $newHours) > 0.0001) {
            $this->applyOffsetTimeToDtr($leaveRequest);
        }

        $logNotes = trim((string) ($validated['admin_notes'] ?? ''));
        if ($logNotes === '') {
            $logNotes = sprintf(
                'Adjusted offset hours from %s to %s.%s',
                $oldFormatted,
                $newFormatted,
                $capped ? ' Requested amount exceeded overtime balance; applied maximum available only.' : ''
            );
            if ($wasApproved && $newHours < $oldHours) {
                $credited = $oldHours - $newHours;
                $creditedMins = (int) round($credited * 60);
                $logNotes .= sprintf(
                    ' Credited back %02d:%02d overtime hours.',
                    intdiv($creditedMins, 60),
                    $creditedMins % 60
                );
            }
        }

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'offset_hours_adjusted',
            'status_before' => $leaveRequest->status,
            'status_after' => $leaveRequest->status,
            'notes' => $logNotes,
            'performed_by' => Auth::id(),
            'changes' => [
                'offset_hours' => [
                    'from' => $oldFormatted,
                    'to' => $newFormatted,
                    'requested' => sprintf('%02d:%02d', intdiv($requestedMinutes, 60), $requestedMinutes % 60),
                    'capped_to_balance' => $capped,
                ],
            ],
        ]);

        $success = 'Offset duration updated to '.$newFormatted.'.';
        if ($capped) {
            $availableLabel = sprintf('%02d:%02d', intdiv($availableMinutes, 60), $availableMinutes % 60);
            $success .= ' Requested hours exceeded overtime balance; only the maximum available ('.$availableLabel.') was applied.';
        } elseif ($wasApproved && $newHours < $oldHours) {
            $success .= ' Excess hours were credited back to the employee overtime balance.';
        } else {
            $success .= ' Employee overtime balance will reflect this change.';
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', $success);
    }

    /**
     * Calendar view of leave requests for easier tracking.
     */
    public function calendar(Request $request)
    {
        $user = $this->requireAuthUser();

        // Use Manila timezone for current date/month context
        $nowManila = Carbon::now('Asia/Manila');
        $monthParam = $request->input('month', $nowManila->format('Y-m'));
        $employeeId = $request->input('employee');
        $departmentId = $request->input('department_id');

        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam, 'Asia/Manila')->startOfMonth();
        } catch (\Exception $e) {
            $currentMonth = $nowManila->copy()->startOfMonth();
        }

        $startOfMonth = $currentMonth->copy()->startOfMonth();
        $endOfMonth = $currentMonth->copy()->endOfMonth();

        // Extend to full weeks for calendar grid
        $startOfCalendar = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY);
        $endOfCalendar = $endOfMonth->copy()->endOfWeek(Carbon::SUNDAY);

        // Base query for leave requests that intersect the calendar range
        // Only show employee leave requests
        // Wrap OR conditions in a single group so employee filter applies to all.
        $leaveQuery = LeaveRequest::with('user')
            ->whereHas('user', function ($q) use ($departmentId, $user) {
                $q->where('role', 'employee');

                // Apply department restrictions if user has Employee Management with restrictions
                if ($user->canAccessEmployeeManagement()) {
                    $allowedDepartmentIds = $user->getAllowedDepartmentIds();
                    if ($allowedDepartmentIds !== null) {
                        $q->whereIn('department_id', $allowedDepartmentIds);
                    }
                }

                // Filter by selected department (user-selected filter)
                if ($departmentId && $user->canManageDepartment($departmentId)) {
                    $q->where('department_id', $departmentId);
                }
            })
            ->coveringCalendarDays() // Convert to Cash has no leave dates: not shown on the calendar
            ->where(function ($outer) use ($startOfCalendar, $endOfCalendar) {
                $outer->where(function ($q) use ($startOfCalendar, $endOfCalendar) {
                    // Requests with a start and end date that overlap the calendar window
                    $q->whereDate('start_date', '<=', $endOfCalendar->toDateString())
                        ->whereDate('end_date', '>=', $startOfCalendar->toDateString());
                })->orWhere(function ($q) use ($startOfCalendar, $endOfCalendar) {
                    // Handle single-day requests where end_date is null
                    $q->whereNull('end_date')
                        ->whereDate('start_date', '>=', $startOfCalendar->toDateString())
                        ->whereDate('start_date', '<=', $endOfCalendar->toDateString());
                });
            });

        if ($employeeId) {
            $leaveQuery->where('user_id', $employeeId);
        }

        $this->applyHrLeaveTypeScope($leaveQuery, $user);

        $leaveRequests = $leaveQuery->get();

        // Prepare map of day => leave entries
        $days = [];
        $period = CarbonPeriod::create($startOfCalendar, $endOfCalendar);

        foreach ($period as $date) {
            $key = $date->toDateString();
            $days[$key] = [
                'date' => $date->copy(),
                'requests' => [],
            ];
        }

        foreach ($leaveRequests as $requestItem) {
            $rangeStart = $requestItem->start_date->copy()->max($startOfCalendar);
            $rangeEnd = ($requestItem->end_date ?? $requestItem->start_date)->copy()->min($endOfCalendar);

            $dayPeriod = CarbonPeriod::create($rangeStart, $rangeEnd);
            foreach ($dayPeriod as $day) {
                $key = $day->toDateString();
                if (! isset($days[$key]) || ! \App\Support\ParentalLeave::countsDate($requestItem->type, $day)) {
                    continue;
                }

                $days[$key]['requests'][] = [
                    'id' => $requestItem->id,
                    'employee' => $requestItem->user,
                    'type_label' => $requestItem->type_label,
                    'status' => $requestItem->status,
                    'reviewed_at' => $requestItem->reviewed_at,
                ];
            }
        }

        $weeks = [];
        $week = [];
        foreach ($days as $day) {
            $week[] = $day;
            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
        }
        if (! empty($week)) {
            $weeks[] = $week;
        }

        $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
        $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');

        // Employees list for sidebar filter (employees only, respecting department restrictions)
        $employeesQuery = \App\Models\User::where('role', 'employee')
            ->where('is_active', true);

        // Apply department restrictions to employee list
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $employeesQuery->whereIn('department_id', $allowedDepartmentIds);
            }
        }

        // Filter by selected department (user-selected filter)
        if ($departmentId && $user->canManageDepartment($departmentId)) {
            $employeesQuery->where('department_id', $departmentId);
        }

        $employees = $employeesQuery->orderBy('name')->get();

        // Get departments for filter dropdown (only departments user can manage)
        $departmentsQuery = Department::active();

        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $departmentsQuery->whereIn('id', $allowedDepartmentIds);
            }
        }

        $departments = $departmentsQuery->orderBy('name')->get();

        return view('admin.leave-requests.calendar', [
            'currentMonth' => $currentMonth,
            'weeks' => $weeks,
            'prevMonth' => $prevMonth,
            'nextMonth' => $nextMonth,
            'employees' => $employees,
            'departments' => $departments,
            'selectedEmployeeId' => $employeeId,
            'selectedDepartmentId' => $departmentId,
            'hrLeaveTypesOnly' => $user->isHr(),
        ]);
    }

    /**
     * Allow admins to file a leave request on behalf of one or more employees (calendar page).
     */
    public function storeForEmployee(Request $request)
    {
        $user = $this->requireAuthUser();

        // Admin-side filing for employees: allow any leave type and any date (including past dates).
        $allowedTypes = $user->isHr()
            ? LeaveRequest::hrViewableTypes()
            : [
                'vacation_leave',
                'sick_leave',
                'maternity_leave',
                'paternity_leave',
                'work_from_home',
                'absent',
                'overtime',
                'offset',
                'additional_time',
                'travel',
                'other',
            ];

        $validated = $request->validate([
            'user_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'user_ids.*' => [
                'required',
                Rule::exists('users', 'id')->where(function ($q) {
                    $q->where('role', 'employee')->where('is_active', true);
                }),
            ],
            'type' => ['required', Rule::in($allowedTypes)],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'reason' => LeaveRequestReasonRequirement::validationRules((string) $request->input('type'), $user),
            'travel_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            // Admin filing: overtime details are optional; fill in later on the request if needed.
            'overtime_hours' => ['nullable', 'regex:/^\d{1,4}:\d{2}$/'],
            'overtime_work_type' => ['nullable', Rule::in(array_keys(LeaveRequest::overtimeWorkTypes()))],
            'overtime_dates' => ['nullable', 'string', 'max:255'],
            'overtime_tasks' => ['nullable', 'string', 'max:2000'],
            'wfh_mode' => ['required_if:type,work_from_home', 'nullable', 'in:working_remotely,request_to_be_excused'],
            'wfh_address' => ['required_if:type,work_from_home', 'nullable', 'string', 'max:255'],
            'wfh_tasks' => ['required_if:type,work_from_home', 'nullable', 'string', 'max:2000', new ClickUpTasksUrlsOnly],
            'offset_hours' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'supporting_documents' => ['nullable', 'array', 'max:5'],
            'supporting_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'reason.required' => LeaveRequestReasonRequirement::requiredMessage((string) $request->input('type')),
        ]);

        if (
            LeaveRequestReasonRequirement::isRequired((string) $validated['type'], $user)
            && trim((string) ($validated['reason'] ?? '')) === ''
        ) {
            return redirect()->back()
                ->withErrors(['reason' => LeaveRequestReasonRequirement::requiredMessage((string) $validated['type'])])
                ->withInput();
        }

        if ($validated['type'] === 'offset') {
            $offsetText = trim((string) ($validated['offset_hours'] ?? ''));
            if ($offsetText !== '' && $this->parseHourMinuteToMinutesForAdminFiling($offsetText) <= 0) {
                return redirect()->back()
                    ->withErrors(['offset_hours' => 'Please enter valid hours to deduct in HH:MM format (e.g., 08:00).'])
                    ->withInput();
            }

            $startDate = Carbon::parse($validated['start_date']);
            $endDate = ! empty($validated['end_date'])
                ? Carbon::parse($validated['end_date'])
                : $startDate->copy();
            $daysRequested = $startDate->diffInDays($endDate) + 1;
            $offsetMinutesNeeded = $offsetText !== ''
                ? $this->parseHourMinuteToMinutesForAdminFiling($offsetText)
                : ($daysRequested * 8 * 60);
            $offsetHoursNeeded = $offsetMinutesNeeded / 60;

            foreach ($validated['user_ids'] as $employeeId) {
                $availableHours = $this->employeeOvertimeBalanceHours((int) $employeeId);
                if ($availableHours <= 0) {
                    $employee = User::find($employeeId);

                    return redirect()->back()
                        ->withErrors([
                            'offset_hours' => ($employee?->name ?? 'Selected employee').' has no overtime balance available to file an offset.',
                        ])
                        ->withInput();
                }
                if ($offsetHoursNeeded > $availableHours) {
                    $employee = User::find($employeeId);
                    $availableMins = (int) round($availableHours * 60);
                    $availableLabel = sprintf('%02d:%02d', intdiv($availableMins, 60), $availableMins % 60);
                    $requestedLabel = $offsetText !== ''
                        ? $offsetText
                        : sprintf('%02d:00', $daysRequested * 8);

                    return redirect()->back()
                        ->withErrors([
                            'offset_hours' => ($employee?->name ?? 'Selected employee')." only has {$availableLabel} overtime balance. Cannot file {$requestedLabel} offset hours over the balance.",
                        ])
                        ->withInput();
                }
            }
        }

        // Maternity / Paternity Leave: day limit per request and required proof document(s).
        if (\App\Support\ParentalLeave::isType($validated['type'])) {
            $maxDaysError = \App\Support\ParentalLeave::maxDaysError(
                $validated['type'],
                (string) $validated['start_date'],
                isset($validated['end_date']) ? (string) $validated['end_date'] : null
            );
            if ($maxDaysError !== null) {
                return redirect()->back()
                    ->withErrors(['end_date' => $maxDaysError])
                    ->withInput();
            }

            if (! $this->requestHasSupportingDocumentUploads($request)) {
                return redirect()->back()
                    ->withErrors(['supporting_documents' => \App\Support\ParentalLeave::missingDocumentsMessage($validated['type'])])
                    ->withInput();
            }

            $ineligibleNames = User::query()
                ->whereIn('id', $validated['user_ids'])
                ->get()
                ->reject(fn (User $employee) => \App\Support\ParentalLeave::isAvailableFor($employee, $validated['type']))
                ->pluck('name');
            if ($ineligibleNames->isNotEmpty()) {
                return redirect()->back()
                    ->withErrors([
                        'user_ids' => \App\Support\ParentalLeave::label($validated['type']).' cannot be filed for: '.$ineligibleNames->join(', ').' (based on the gender on their profile).',
                    ])
                    ->withInput();
            }
        }

        if ($validated['type'] === 'overtime') {
            $overtimeTasks = trim((string) ($validated['overtime_tasks'] ?? ''));
            if ($overtimeTasks !== '') {
                $clickUpRule = new ClickUpTasksUrlsOnly;
                $validator = validator(['overtime_tasks' => $overtimeTasks], [
                    'overtime_tasks' => [$clickUpRule],
                ]);
                if ($validator->fails()) {
                    return redirect()->back()
                        ->withErrors($validator)
                        ->withInput();
                }
            }
        }

        $reasonToStore = $this->buildReasonStringForAdminFiledEmployeeLeave($validated, $request);

        $employeeIds = $validated['user_ids'];

        // Validate that user can manage all selected employees' departments
        foreach ($employeeIds as $employeeId) {
            $employee = User::findOrFail($employeeId);
            if (! $user->canManageDepartment($employee->department_id)) {
                return redirect()->back()
                    ->withErrors(['user_ids' => "You don't have permission to file leave for employees in this department."])
                    ->withInput();
            }
        }

        // Admins can file leave requests for any date (including past dates) for any leave type
        // No date restrictions for admin-filed leave requests

        $startDate = Carbon::parse($validated['start_date']);
        $endDate = $validated['end_date']
            ? Carbon::parse($validated['end_date'])
            : $startDate;
        $daysRequested = $startDate->diffInDays($endDate) + 1;

        $currentYear = now()->year;
        $defaultVacation = (float) Setting::get('default_vacation_balance', 15);
        $defaultSick = (float) Setting::get('default_sick_leave_balance', 10);

        $createdCount = 0;
        $failedEmployees = [];

        // Process each selected employee
        foreach ($employeeIds as $employeeId) {
            $employee = User::findOrFail($employeeId);

            // Balance check (shared Leave Credits pool) for vacation and sick leave
            if (in_array($validated['type'], ['vacation_leave', 'sick_leave'], true)) {
                $leaveBalance = LeaveBalance::firstOrCreateWithCarryover(
                    (int) $employee->id,
                    (int) $currentYear,
                    (float) $defaultVacation,
                    (float) $defaultSick
                );

                $usedLeaveCredits = LeaveRequest::where('user_id', $employee->id)
                    ->whereIn('type', ['leave', 'vacation_leave', 'sick_leave', 'leave_credits_convert_to_cash'])
                    ->where('status', 'approved')
                    ->chargedToLeaveCreditYear((int) $currentYear)
                    ->get()
                    ->sum->days;

                $combinedAllowance = (float) $leaveBalance->vacation_allowance + (float) $leaveBalance->sick_allowance;
                $remainingLeaveCredits = max($combinedAllowance - $usedLeaveCredits, 0);

                if ($daysRequested > $remainingLeaveCredits) {
                    $failedEmployees[] = [
                        'name' => $employee->name,
                        'reason' => "only has {$remainingLeaveCredits} day(s) of Leave Credits remaining. Requested {$daysRequested} day(s).",
                    ];

                    continue;
                }
            }

            // All requests (including travel) are pending until explicitly approved
            $travelHours = $validated['type'] === 'travel' ? (float) ($validated['travel_hours'] ?? 8.0) : null;
            [$supportingPaths, $legacySupportingPath] = $this->storeSupportingDocumentsFromRequest($request);
            $leaveRequest = LeaveRequest::create([
                'user_id' => $employee->id,
                'type' => $validated['type'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? $validated['start_date'],
                'reason' => $reasonToStore,
                'travel_hours' => $travelHours,
                'supporting_document_path' => $legacySupportingPath,
                'supporting_document_paths' => $supportingPaths,
                'status' => 'pending',
                'reviewed_by' => null,
                'reviewed_at' => null,
                'credit_on_approval' => $validated['type'] === 'overtime',
            ]);

            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'filed_by_admin',
                'status_before' => null,
                'status_after' => 'pending',
                'notes' => 'Filed by admin on behalf of employee',
                'performed_by' => Auth::id(),
            ]);

            Log::info('Admin filed leave request for employee', [
                'leave_request_id' => $leaveRequest->id,
                'employee_id' => $employee->id,
                'admin_id' => Auth::id(),
                'type' => $validated['type'],
                'status' => 'pending',
            ]);

            $createdCount++;
        }

        // Prepare success/error messages
        $message = '';
        if ($createdCount > 0) {
            $message = "Leave request filed for {$createdCount} employee(s).".($validated['type'] === 'travel' ? ' Travel requests are subject to approval.' : '');
        }
        if (count($failedEmployees) > 0) {
            $failedNames = collect($failedEmployees)->pluck('name')->join(', ');
            $message .= " Failed for: {$failedNames} (insufficient leave balance).";
        }

        if ($createdCount === 0) {
            return back()->withErrors([
                'user_ids' => 'No leave requests were created. All selected employees have insufficient leave balance.',
            ])->withInput();
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Approve a leave request.
     */
    public function approve(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        // Ensure user relationship is loaded
        $leaveRequest->load('user');

        if (
            $leaveRequest->type === 'work_from_home'
            && $leaveRequest->user?->role === 'employee'
            && ! WorkFromHomeQuota::isAdminFiledRequest($leaveRequest)
        ) {
            $wfhQuotaError = WorkFromHomeQuota::validateApproval($leaveRequest);
            if ($wfhQuotaError !== null) {
                return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                    ->withErrors(['approval' => $wfhQuotaError]);
            }
        }

        if (! $leaveRequest->isAttendanceOvertimeReadyForApproval()) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->withErrors(['approval' => 'The student must complete the overtime request details (reason, ClickUp tasks, and supporting documents) before this can be approved.']);
        }

        $statusBefore = $leaveRequest->status;

        $leaveRequest->update([
            'status' => 'approved',
            'admin_notes' => $request->admin_notes,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        // Log the approval action
        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'approved',
            'status_before' => $statusBefore,
            'status_after' => 'approved',
            'notes' => $request->admin_notes,
            'performed_by' => Auth::id(),
        ]);

        $this->applyApprovedCreditsForType($leaveRequest);

        RequestApprovalNotifier::leaveRequestApproved($leaveRequest, $statusBefore);

        // Send email notification to employee
        try {
            MailConfigService::configure();

            Log::info('Sending leave request approval email to user', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
                'user_name' => $leaveRequest->user->name,
            ]);

            Mail::to($leaveRequest->user->email)->send(
                new LeaveRequestStatusUpdate(
                    $leaveRequest,
                    'approved',
                    $this->normalizedLeaveRequestMailNotes($leaveRequest->admin_notes)
                )
            );

            Log::info('Leave request approval email sent successfully', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request approval email', [
                'user_email' => $leaveRequest->user->email ?? 'unknown',
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            // Don't fail the request if email fails
        }

        if ($leaveRequest->user?->role === 'student') {
            StudentMeritRulesNotice::syncForStudent($leaveRequest->user);
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Leave request approved successfully.');
    }

    /**
     * Accept a student absent/excused/other leave request as officially excused (no demerit).
     * Only admin accounts with full / student-management access may use this action.
     */
    public function acceptAsOfficiallyExcused(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $actor = Auth::user();

        if (! $actor || ! $actor->canAcceptOfficiallyExcusedLeave()) {
            abort(403, 'Only admins with full access can accept a request as officially excused.');
        }

        $leaveRequest->load('user');

        if ($leaveRequest->user?->role !== 'student') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('error', 'This action is only available for student leave requests.');
        }

        if (! in_array($leaveRequest->type, ['absent', 'excused', 'other'], true)) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('error', 'This action is only available for absent, excused, or other leave requests.');
        }

        if (! $leaveRequest->isPending() && $leaveRequest->status !== 'for_more_verification') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('error', 'This request has already been processed.');
        }

        $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        $statusBefore = $leaveRequest->status;

        $leaveRequest->update([
            'status' => 'approved',
            'admin_officially_excused' => true,
            'admin_notes' => $request->admin_notes,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
        ]);

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'admin_officially_excused',
            'status_before' => $statusBefore,
            'status_after' => 'approved',
            'notes' => $request->admin_notes
                ? 'Accepted as officially excused. '.$request->admin_notes
                : 'Accepted as officially excused (school letter on file).',
            'performed_by' => $actor->id,
        ]);

        RequestApprovalNotifier::leaveRequestApproved($leaveRequest, $statusBefore, true);

        try {
            MailConfigService::configure();

            Mail::to($leaveRequest->user->email)->send(
                new LeaveRequestStatusUpdate(
                    $leaveRequest,
                    'approved',
                    $this->normalizedLeaveRequestMailNotes(
                        'Your leave request has been accepted as officially excused and will not count toward demerits.'
                        .($request->admin_notes ? ' '.$request->admin_notes : '')
                    )
                )
            );
        } catch (\Exception $e) {
            Log::error('Failed to send officially excused email', [
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
            ]);
        }

        StudentMeritRulesNotice::syncForStudent($leaveRequest->user);

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Leave request accepted as officially excused. This absence will not count toward the student\'s demerits.');
    }

    /**
     * Force approve an offset leave request when employee has negative overtime balance.
     * This allows approving offset requests even when it would make the balance more negative.
     */
    public function forceAccept(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        // Only allow force accept for offset requests
        if ($leaveRequest->type !== 'offset') {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('error', 'Force accept is only available for offset requests.');
        }

        // Only allow for pending requests
        if (! $leaveRequest->isPending()) {
            return $this->redirectToAdminLeaveRequestShow($leaveRequest)
                ->with('error', 'This request has already been processed.');
        }

        $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        // Ensure user relationship is loaded
        $leaveRequest->load('user');

        $statusBefore = $leaveRequest->status;

        $leaveRequest->update([
            'status' => 'approved',
            'admin_notes' => ($request->admin_notes ?? '').' [Force Accepted - Negative Balance]',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        // Log the force approval action
        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'approved',
            'status_before' => $statusBefore,
            'status_after' => 'approved',
            'notes' => ($request->admin_notes ?? '').' [Force Accepted - Negative Balance]',
            'performed_by' => Auth::id(),
        ]);

        // Same DTR credit path as normal approve (offset hours into DTR / overtime ledger).
        $this->applyApprovedCreditsForType($leaveRequest);

        RequestApprovalNotifier::leaveRequestApproved($leaveRequest, $statusBefore);

        // Send email notification to employee
        try {
            MailConfigService::configure();

            Log::info('Sending leave request force acceptance email to user', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
                'user_name' => $leaveRequest->user->name,
            ]);

            Mail::to($leaveRequest->user->email)->send(
                new LeaveRequestStatusUpdate(
                    $leaveRequest,
                    'approved',
                    $this->normalizedLeaveRequestMailNotes($leaveRequest->admin_notes)
                )
            );

            Log::info('Leave request force acceptance email sent successfully', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request force acceptance email', [
                'user_email' => $leaveRequest->user->email ?? 'unknown',
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            // Don't fail the request if email fails
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Offset request force accepted. Negative balance and DTR offset hours were applied.');
    }

    /**
     * Reject a leave request.
     */
    public function reject(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        // Ensure user relationship is loaded
        $leaveRequest->load('user');

        $statusBefore = $leaveRequest->status;

        $leaveRequest->update([
            'status' => 'rejected',
            'admin_notes' => $request->admin_notes,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        // Log the rejection action
        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'rejected',
            'status_before' => $statusBefore,
            'status_after' => 'rejected',
            'notes' => $request->admin_notes,
            'performed_by' => Auth::id(),
        ]);

        // Send email notification to employee
        try {
            MailConfigService::configure();

            Log::info('Sending leave request rejection email to user', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
                'user_name' => $leaveRequest->user->name,
            ]);

            Mail::to($leaveRequest->user->email)->send(
                new LeaveRequestStatusUpdate(
                    $leaveRequest,
                    'rejected',
                    $this->normalizedLeaveRequestMailNotes($leaveRequest->admin_notes)
                )
            );

            Log::info('Leave request rejection email sent successfully', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request rejection email', [
                'user_email' => $leaveRequest->user->email ?? 'unknown',
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            // Don't fail the request if email fails
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Leave request rejected successfully.');
    }

    /**
     * Mark a leave request as requiring further verification.
     */
    public function verify(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $request->validate([
            'admin_notes' => 'required|string|max:1000',
        ]);

        $leaveRequest->load('user');
        $statusBefore = $leaveRequest->status;

        $leaveRequest->update([
            'status' => 'for_more_verification',
            'admin_notes' => $request->admin_notes,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'for_more_verification',
            'status_before' => $statusBefore,
            'status_after' => 'for_more_verification',
            'notes' => $request->admin_notes,
            'performed_by' => Auth::id(),
        ]);

        try {
            MailConfigService::configure();

            Log::info('Sending leave request for-more-verification email to user', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
                'user_name' => $leaveRequest->user->name,
            ]);

            Mail::to($leaveRequest->user->email)->send(
                new LeaveRequestStatusUpdate(
                    $leaveRequest,
                    'for_more_verification',
                    $this->normalizedLeaveRequestMailNotes($leaveRequest->admin_notes)
                )
            );

            Log::info('Leave request for-more-verification email sent successfully', [
                'user_email' => $leaveRequest->user->email,
                'leave_request_id' => $leaveRequest->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request verification email', [
                'user_email' => $leaveRequest->user->email ?? 'unknown',
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            // Don't fail the request if email fails
        }

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Leave request marked for more verification.');
    }

    /**
     * Resubmit a leave request (mark as pending again for correction).
     */
    public function resubmit(Request $request, LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        // Ensure user relationship is loaded
        $leaveRequest->load('user');

        $statusBefore = $leaveRequest->status;

        // If request was already approved, revert any previously credited DTR time
        // when moving it to Resubmission Requested (pending).
        if ($statusBefore === 'approved') {
            // Force rollback on the actual approved -> resubmission transition.
            // Do not skip because of prior reconciliation markers.
            $this->revertApprovedCreditOnResubmission($leaveRequest, true);
        }

        $adminNotes = $request->admin_notes
            ? ($leaveRequest->admin_notes ? $leaveRequest->admin_notes."\n\n[Resubmission Request]: ".$request->admin_notes : $request->admin_notes)
            : $leaveRequest->admin_notes;

        $leaveRequest->update([
            'status' => 'pending',
            'admin_notes' => $adminNotes,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        // Log the resubmission request action
        LeaveRequestLog::create([
            'leave_request_id' => $leaveRequest->id,
            'action' => 'resubmission_requested',
            'status_before' => $statusBefore,
            'status_after' => 'pending',
            'notes' => $request->admin_notes,
            'performed_by' => Auth::id(),
        ]);

        $leaveRequest->refresh();

        app(LeaveRequestStaleResubmissionService::class)->notifyUserResubmissionRequested(
            $leaveRequest,
            $this->normalizedLeaveRequestMailNotes($leaveRequest->admin_notes)
        );

        return $this->redirectToAdminLeaveRequestShow($leaveRequest)
            ->with('success', 'Leave request marked for resubmission. The employee will need to correct any errors.');
    }

    /**
     * Display a listing of all student leave requests.
     */
    public function studentIndex(Request $request)
    {
        $this->reconcilePendingAdditionalTimeRollbacks();
        $user = $this->requireAuthUser();
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $query = LeaveRequest::with(['user', 'reviewer', 'dtrTimeRequest'])
            ->whereHas('user', function ($q) use ($allowedDepartmentIds) {
                $q->where('role', 'student');
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
            });

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Filter by type
        if ($request->has('type') && $request->type) {
            $this->applyStudentLeaveTypeFilter($query, (string) $request->type);
        }

        // Filter by student
        if ($request->has('student') && $request->student) {
            $query->where('user_id', $request->student);
        }

        // Search (student name/email, request fields, IDs)
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search)
                        ->orWhere('user_id', (int) $search);
                }

                $q->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $leaveRequests = $query->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->appends($request->query());

        // Statistics
        $baseQuery = LeaveRequest::whereHas('user', function ($q) {
            $q->where('role', 'student');
        });
        if ($allowedDepartmentIds !== null) {
            $baseQuery->whereHas('user', function ($q) use ($allowedDepartmentIds) {
                $q->whereIn('department_id', $allowedDepartmentIds);
            });
        }
        if ($request->has('student') && $request->student) {
            $baseQuery->where('user_id', $request->student);
        }
        if ($request->has('type') && $request->type) {
            $this->applyStudentLeaveTypeFilter($baseQuery, (string) $request->type);
        }
        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search)
                        ->orWhere('user_id', (int) $search);
                }

                $q->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'for_more_verification' => (clone $baseQuery)->where('status', 'for_more_verification')->count(),
        ];

        $students = \App\Models\User::where('role', 'student')
            ->where('is_active', true)
            ->when($allowedDepartmentIds !== null, function ($q) use ($allowedDepartmentIds) {
                $q->whereIn('department_id', $allowedDepartmentIds);
            })
            ->orderBy('name')
            ->get();

        return view('admin.leave-requests.student-index', compact('leaveRequests', 'stats', 'students', 'search', 'perPage'));
    }

    /**
     * Calendar view of student leave requests for easier tracking.
     */
    public function studentCalendar(Request $request)
    {
        $user = $this->requireAuthUser();
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        // Use Manila timezone for current date/month context
        $nowManila = Carbon::now('Asia/Manila');
        $monthParam = $request->input('month', $nowManila->format('Y-m'));
        $studentId = $request->input('student');

        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam, 'Asia/Manila')->startOfMonth();
        } catch (\Exception $e) {
            $currentMonth = $nowManila->copy()->startOfMonth();
        }

        $startOfMonth = $currentMonth->copy()->startOfMonth();
        $endOfMonth = $currentMonth->copy()->endOfMonth();

        // Extend to full weeks for calendar grid
        $startOfCalendar = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY);
        $endOfCalendar = $endOfMonth->copy()->endOfWeek(Carbon::SUNDAY);

        // Base query for leave requests that intersect the calendar range (students only)
        $leaveQuery = LeaveRequest::with('user')
            ->whereHas('user', function ($q) use ($allowedDepartmentIds) {
                $q->where('role', 'student');
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
            })
            ->where(function ($outer) use ($startOfCalendar, $endOfCalendar) {
                $outer->where(function ($q) use ($startOfCalendar, $endOfCalendar) {
                    // Requests with a start and end date that overlap the calendar window
                    $q->whereDate('start_date', '<=', $endOfCalendar->toDateString())
                        ->whereDate('end_date', '>=', $startOfCalendar->toDateString());
                })->orWhere(function ($q) use ($startOfCalendar, $endOfCalendar) {
                    // Handle single-day requests where end_date is null
                    $q->whereNull('end_date')
                        ->whereDate('start_date', '>=', $startOfCalendar->toDateString())
                        ->whereDate('start_date', '<=', $endOfCalendar->toDateString());
                });
            });

        if ($studentId) {
            $studentFilterQuery = User::where('id', $studentId)->where('role', 'student');
            if ($allowedDepartmentIds !== null) {
                $studentFilterQuery->whereIn('department_id', $allowedDepartmentIds);
            }
            if ($studentFilterQuery->exists()) {
                $leaveQuery->where('user_id', $studentId);
            }
        }

        $leaveRequests = $leaveQuery->get();

        // Prepare map of day => leave entries
        $days = [];
        $period = CarbonPeriod::create($startOfCalendar, $endOfCalendar);

        foreach ($period as $date) {
            $key = $date->toDateString();
            $days[$key] = [
                'date' => $date->copy(),
                'requests' => [],
            ];
        }

        foreach ($leaveRequests as $requestItem) {
            $rangeStart = $requestItem->start_date->copy()->max($startOfCalendar);
            $rangeEnd = ($requestItem->end_date ?? $requestItem->start_date)->copy()->min($endOfCalendar);

            $dayPeriod = CarbonPeriod::create($rangeStart, $rangeEnd);
            foreach ($dayPeriod as $day) {
                $key = $day->toDateString();
                if (! isset($days[$key])) {
                    continue;
                }

                $days[$key]['requests'][] = [
                    'id' => $requestItem->id,
                    'student' => $requestItem->user,
                    'type_label' => $requestItem->type_label,
                    'status' => $requestItem->status,
                ];
            }
        }

        $weeks = [];
        $week = [];
        foreach ($days as $day) {
            $week[] = $day;
            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
        }
        if (! empty($week)) {
            $weeks[] = $week;
        }

        $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
        $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');

        // Students list for sidebar filter (students only)
        // Only show students who haven't met their required training hours
        $allStudents = \App\Models\User::where('role', 'student')
            ->where('is_active', true)
            ->when($allowedDepartmentIds !== null, function ($q) use ($allowedDepartmentIds) {
                $q->whereIn('department_id', $allowedDepartmentIds);
            })
            ->get();

        // Get total DTR hours for all students
        $studentIds = $allStudents->pluck('id');
        $totalsByStudent = \App\Models\Dtr::whereIn('user_id', $studentIds)
            ->selectRaw('user_id, COALESCE(SUM(total_hours), 0) as total_hours_sum')
            ->groupBy('user_id')
            ->pluck('total_hours_sum', 'user_id');

        // Filter students: only show those who haven't met their required time
        // (total DTR hours < required_training_hours, or required_training_hours is null/0)
        // Also exclude disabled accounts
        $students = $allStudents->filter(function ($student) use ($totalsByStudent) {
            // Exclude disabled accounts
            if (! $student->is_active) {
                return false;
            }

            $requiredHours = (float) ($student->required_training_hours ?? 0);
            $totalDtrHours = (float) ($totalsByStudent[$student->id] ?? 0);

            // If no required hours set, show the student (they haven't met undefined requirement)
            if ($requiredHours <= 0) {
                return true;
            }

            // Only show if total DTR hours < required hours (hasn't met requirement)
            return $totalDtrHours < $requiredHours;
        })->sortBy('name')->values();

        return view('admin.leave-requests.student-calendar', [
            'currentMonth' => $currentMonth,
            'weeks' => $weeks,
            'prevMonth' => $prevMonth,
            'nextMonth' => $nextMonth,
            'students' => $students,
            // For filing leave, allow selecting from all active students
            'studentsForFiling' => $allStudents->sortBy('name')->values(),
            'selectedStudent' => $studentId,
        ]);
    }

    /**
     * Allow admins to file a leave request on behalf of one or more students (student calendar page).
     * Supports bulk filing (one request per selected student).
     */
    public function storeForStudent(Request $request)
    {
        $user = $this->requireAuthUser();
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => [
                'required',
                Rule::exists('users', 'id')->where(function ($q) {
                    $q->where('role', 'student')->where('is_active', true);
                }),
            ],
            'type' => ['required', Rule::in(['additional_time', 'absent', 'other'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'reason' => LeaveRequestReasonRequirement::validationRules((string) $request->input('type'), $user),
            'supporting_documents' => ['nullable', 'array', 'max:5'],
            'supporting_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'reason.required' => LeaveRequestReasonRequirement::requiredMessage((string) $request->input('type')),
        ]);

        if (
            LeaveRequestReasonRequirement::isRequired((string) $validated['type'], $user)
            && trim((string) ($validated['reason'] ?? '')) === ''
        ) {
            return redirect()->back()
                ->withErrors(['reason' => LeaveRequestReasonRequirement::requiredMessage((string) $validated['type'])])
                ->withInput();
        }

        $typeInput = $validated['type'];
        // Admins with student leave access may file any date, including past dates.

        $startDate = Carbon::parse($validated['start_date']);
        $endDate = $validated['end_date'] ? Carbon::parse($validated['end_date']) : $startDate;
        $daysRequested = $startDate->diffInDays($endDate) + 1;

        $createdCount = 0;

        foreach ($validated['student_ids'] as $studentId) {
            $student = User::findOrFail($studentId);
            if ($allowedDepartmentIds !== null && ! in_array($student->department_id, $allowedDepartmentIds, true)) {
                continue;
            }

            [$supportingPaths, $legacySupportingPath] = $this->storeSupportingDocumentsFromRequest($request);
            $leaveRequest = LeaveRequest::create([
                'user_id' => $student->id,
                'type' => $validated['type'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? $validated['start_date'],
                'reason' => $validated['reason'] ?? '',
                'supporting_document_path' => $legacySupportingPath,
                'supporting_document_paths' => $supportingPaths,
                'status' => 'pending',
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'filed_by_admin',
                'status_before' => null,
                'status_after' => 'pending',
                'notes' => 'Filed by admin on behalf of student',
                'performed_by' => Auth::id(),
            ]);

            Log::info('Admin filed leave request for student', [
                'leave_request_id' => $leaveRequest->id,
                'student_id' => $student->id,
                'admin_id' => Auth::id(),
                'type' => $validated['type'],
                'days' => $daysRequested,
            ]);

            $createdCount++;
        }

        if ($createdCount === 0) {
            return redirect()->back()->withErrors([
                'student_ids' => 'No leave requests were created. Selected students are outside your assigned departments.',
            ])->withInput();
        }

        return redirect()->back()->with('success', "Leave request filed for {$createdCount} student(s).");
    }

    /**
     * Credit Additional Time leave requests to DTR total hours.
     * 1 day = 8.00 hours added to total_hours; overtime recalculated.
     */
    private function applyAdditionalTimeToDtr(LeaveRequest $leaveRequest): void
    {
        $rawReason = (string) ($leaveRequest->reason ?? '');
        $hoursToCredit = null;
        $hoursLabel = null;

        if (preg_match('/Additional Time Hours:\s*(\d{1,3}):(\d{2})/', $rawReason, $m)) {
            $hours = (int) $m[1];
            $minutes = (int) $m[2];
            if ($minutes >= 0 && $minutes <= 59) {
                $hoursToCredit = $hours + ($minutes / 60);
                $hoursLabel = $m[1].':'.$m[2];
            }
        } elseif (preg_match('/Total Overtime Hours:\s*(\d{1,3}):(\d{2})/', $rawReason, $m)) {
            $hours = (int) $m[1];
            $minutes = (int) $m[2];
            if ($minutes >= 0 && $minutes <= 59) {
                $hoursToCredit = $hours + ($minutes / 60);
                $hoursLabel = str_pad((string) $hours, 2, '0', STR_PAD_LEFT).':'.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT);
            }
        }

        if ($hoursToCredit !== null && $hoursToCredit > 0) {
            $date = Carbon::parse($leaveRequest->start_date);
            $dtr = $this->findOrCreateDtrRecord(
                (int) $leaveRequest->user_id,
                $date->toDateString(),
                'present'
            );

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $newTotal = $existingTotal + $hoursToCredit;
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = max($newTotal - 8.0, 0);
            $additionalTimeRemark = "Additional Time ({$hoursLabel})";
            $existingRemarks = (string) ($dtr->remarks ?? '');
            if ($existingRemarks === '') {
                $dtr->remarks = $additionalTimeRemark;
            } elseif (strpos($existingRemarks, $additionalTimeRemark) === false) {
                $dtr->remarks = $existingRemarks.'; '.$additionalTimeRemark;
            }
            $dtr->save();

            return;
        }

        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = $this->findOrCreateDtrRecord(
                (int) $leaveRequest->user_id,
                $date->toDateString(),
                'present'
            );

            $existingTotal = (float) $dtr->total_hours;
            $newTotal = $existingTotal + 8.0; // 1 day = 8 hours
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = max($newTotal - 8.0, 0);
            $existingRemarks = (string) ($dtr->remarks ?? '');
            $additionalTimeRemark = 'Additional Time';
            if ($existingRemarks === '') {
                $dtr->remarks = $additionalTimeRemark;
            } elseif (strpos($existingRemarks, $additionalTimeRemark) === false) {
                $dtr->remarks = $existingRemarks.'; '.$additionalTimeRemark;
            }

            $dtr->save();
        }
    }

    /**
     * Revert Additional Time credits from DTR when moving an approved request
     * back to resubmission (pending).
     */
    private function revertAdditionalTimeFromDtr(LeaveRequest $leaveRequest, bool $force = false): void
    {
        $alreadyReverted = LeaveRequestLog::where('leave_request_id', $leaveRequest->id)
            ->where('action', 'additional_time_reverted')
            ->exists();
        if (! $force && $alreadyReverted) {
            return;
        }

        $didRevert = false;
        $rawReason = (string) ($leaveRequest->reason ?? '');
        if (preg_match('/Additional Time Hours:\s*(\d{1,3}):(\d{2})/', $rawReason, $m)) {
            $hours = (int) $m[1];
            $minutes = (int) $m[2];
            if ($minutes >= 0 && $minutes <= 59) {
                $hoursToDeduct = $hours + ($minutes / 60);
                if ($hoursToDeduct > 0) {
                    $remarkToken = "Additional Time ({$hours}:".str_pad((string) $minutes, 2, '0', STR_PAD_LEFT).')';
                    $date = Carbon::parse($leaveRequest->start_date);
                    $dtr = Dtr::where('user_id', $leaveRequest->user_id)
                        ->whereDate('date', $date->toDateString())
                        ->first();

                    if ($dtr) {
                        $existingRemarks = (string) ($dtr->remarks ?? '');
                        $existingTotal = (float) ($dtr->total_hours ?? 0);
                        $newTotal = max($existingTotal - $hoursToDeduct, 0);
                        $dtr->total_hours = $newTotal;
                        $dtr->overtime_hours = max($newTotal - 8.0, 0);
                        if ($existingRemarks !== '' && strpos($existingRemarks, $remarkToken) !== false) {
                            $dtr->remarks = trim(str_replace([$remarkToken.'; ', '; '.$remarkToken, $remarkToken], '', $existingRemarks));
                        }
                        $dtr->save();
                        $didRevert = true;
                    }

                    if ($didRevert) {
                        LeaveRequestLog::create([
                            'leave_request_id' => $leaveRequest->id,
                            'action' => 'additional_time_reverted',
                            'status_before' => 'approved',
                            'status_after' => 'pending',
                            'notes' => 'Reverted credited Additional Time from DTR during resubmission request.',
                            'performed_by' => Auth::id(),
                        ]);
                    }

                    return;
                }
            }
        }

        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = Dtr::where('user_id', $leaveRequest->user_id)
                ->whereDate('date', $date->toDateString())
                ->first();

            if (! $dtr) {
                continue;
            }

            $existingRemarks = (string) ($dtr->remarks ?? '');

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $newTotal = max($existingTotal - 8.0, 0);
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = max($newTotal - 8.0, 0);
            if ($existingRemarks !== '' && strpos($existingRemarks, 'Additional Time') !== false) {
                $dtr->remarks = trim(str_replace(['Additional Time; ', '; Additional Time', 'Additional Time'], '', $existingRemarks));
            }
            $dtr->save();
            $didRevert = true;
        }

        if ($didRevert) {
            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'additional_time_reverted',
                'status_before' => 'approved',
                'status_after' => 'pending',
                'notes' => 'Reverted credited Additional Time from DTR during resubmission request.',
                'performed_by' => Auth::id(),
            ]);
        }
    }

    /**
     * One-pass reconciliation for already pending resubmission Additional Time requests.
     */
    private function reconcilePendingAdditionalTimeRollbacks(): void
    {
        LeaveRequest::query()
            ->select(['id', 'user_id', 'type', 'status', 'start_date', 'end_date', 'reason', 'travel_hours'])
            ->whereIn('type', ['additional_time', 'leave', 'vacation_leave', 'sick_leave', 'maternity_leave', 'paternity_leave', 'travel'])
            ->where('status', 'pending')
            ->whereHas('logs', function ($q) {
                $q->where('action', 'approved');
            })
            ->whereHas('logs', function ($q) {
                $q->where('action', 'resubmission_requested');
            })
            ->whereDoesntHave('logs', function ($q) {
                $q->whereIn('action', ['additional_time_reverted', 'leave_time_reverted', 'travel_time_reverted']);
            })
            ->orderBy('id')
            ->chunkById(25, function ($pending): void {
                foreach ($pending as $leaveRequest) {
                    if ($this->leaveRequestInclusiveDayCount($leaveRequest) > self::MAX_LEAVE_DTR_DAYS_PER_REQUEST) {
                        Log::warning('Skipped leave DTR reconciliation: date span too large', [
                            'leave_request_id' => $leaveRequest->id,
                        ]);

                        continue;
                    }

                    $this->revertApprovedCreditOnResubmission($leaveRequest);
                }
            });
    }

    private function revertApprovedCreditOnResubmission(LeaveRequest $leaveRequest, bool $force = false): void
    {
        $leaveRequest->loadMissing('user');

        if ($leaveRequest->type === 'additional_time') {
            if (
                $leaveRequest->user?->role === 'student'
                && \App\Support\StudentOvertimeLeaveRequest::parseForLeaveRequest($leaveRequest) !== null
            ) {
                \App\Support\StudentOvertimeLeaveRequest::revertFromDtr($leaveRequest);

                return;
            }

            $this->revertAdditionalTimeFromDtr($leaveRequest, $force);

            return;
        }

        if (in_array($leaveRequest->type, ['leave', 'vacation_leave', 'sick_leave', 'maternity_leave', 'paternity_leave'], true)) {
            $this->revertLeaveTimeFromDtr($leaveRequest, $force);

            return;
        }

        if ($leaveRequest->type === 'travel') {
            $this->revertTravelTimeFromDtr($leaveRequest, (float) ($leaveRequest->travel_hours ?? 8.0), $force);

            return;
        }

        if ($leaveRequest->type === 'offset') {
            $this->revertOffsetFromDtr($leaveRequest, $force);

            return;
        }

        if ($leaveRequest->type === 'overtime' && $leaveRequest->user?->role === 'student') {
            \App\Support\StudentOvertimeLeaveRequest::revertFromDtr($leaveRequest);
        }
    }

    /**
     * Apply DTR credits for an already-approved request based on its current type.
     */
    private function applyApprovedCreditsForType(LeaveRequest $leaveRequest): void
    {
        $leaveRequest->loadMissing('user');

        if ($leaveRequest->type === 'additional_time') {
            // Attendance-filed Additional Time uses the overtime reason format
            // ("Total Overtime Hours"). Prefer that credit path when parseable.
            if (
                $leaveRequest->user?->role === 'student'
                && \App\Support\StudentOvertimeLeaveRequest::parseForLeaveRequest($leaveRequest) !== null
            ) {
                \App\Support\StudentOvertimeLeaveRequest::applyApprovedToDtr($leaveRequest);

                return;
            }

            $this->applyAdditionalTimeToDtr($leaveRequest);

            return;
        }

        // Convert to Cash only deducts Leave Credits (tracked via approved request days). No DTR time.
        if (! LeaveRequest::typeCoversCalendarDays($leaveRequest->type)) {
            return;
        }

        // Maternity / Paternity Leave are paid leaves: credited to the DTR like Vacation / Sick Leave.
        if (in_array($leaveRequest->type, ['leave', 'vacation_leave', 'sick_leave', 'maternity_leave', 'paternity_leave'], true)) {
            $this->applyLeaveTimeToDtr($leaveRequest);

            return;
        }

        if ($leaveRequest->type === 'travel') {
            $this->applyTravelTimeToDtr($leaveRequest, (float) ($leaveRequest->travel_hours ?? 8.0));

            return;
        }

        if ($leaveRequest->type === 'offset') {
            $this->applyOffsetTimeToDtr($leaveRequest);

            return;
        }

        if ($leaveRequest->type === 'overtime' && $leaveRequest->user?->role === 'student') {
            \App\Support\StudentOvertimeLeaveRequest::applyApprovedToDtr($leaveRequest);
        }
    }

    private function applyHrLeaveTypeScope(Builder $query, User $user): void
    {
        if ($user->isHr()) {
            $query->whereIn('type', LeaveRequest::hrViewableTypes());
        }
    }

    /**
     * @return array{immediate_supervisor: string, hr_admin: string, cto: string}
     */
    private function leaveRequestSignatories(LeaveRequest $leaveRequest): array
    {
        return LeaveRequestSignatorySettings::signatoriesForLeaveRequest($leaveRequest);
    }

    private function assertCanAccessEmployeeLeaveRequest(LeaveRequest $leaveRequest): User
    {
        $authUser = $this->requireAuthUser();
        $leaveRequest->loadMissing('user');

        if (! $leaveRequest->user) {
            abort(404, 'Leave request user not found.');
        }

        if ($authUser->isHr() && ! LeaveRequest::isHrViewableType($leaveRequest->type)) {
            abort(403, 'You do not have permission to access this leave request type.');
        }

        return $authUser;
    }

    /**
     * Filter student leave requests by displayed type (Official Excused vs student-filed Absent).
     */
    private function applyStudentLeaveTypeFilter($query, string $type): void
    {
        if ($type === 'official_excused') {
            $query->whereIn('type', ['absent', 'excused'])
                ->where(function ($scoped): void {
                    $scoped->whereNotNull('teacher_excused_batch')
                        ->orWhereHas('logs', function ($logs): void {
                            $logs->where('action', 'filed_by_teacher');
                        });
                });

            return;
        }

        if ($type === 'excused') {
            $query->where('type', 'excused')
                ->countingTowardAbsenceMerits();

            return;
        }

        if ($type === 'absent') {
            $query->where('type', 'absent')
                ->countingTowardAbsenceMerits();

            return;
        }

        if ($type === 'additional_time') {
            $query->whereIn('type', ['additional_time', 'overtime']);

            return;
        }

        $query->where('type', $type);
    }

    /**
     * Whether the user may edit type/dates on a leave request details page.
     * Employees: Leave Requests sub-feature. Students: Student Leave Requests sub-feature.
     */
    private function userCanManageLeaveRequest(LeaveRequest $leaveRequest, User $authUser): bool
    {
        $subject = $leaveRequest->user;
        if (! $subject) {
            return false;
        }

        if ($authUser->isSuperAdmin()) {
            return true;
        }

        if ($subject->role === 'employee') {
            return $authUser->canAccessEmployeeFeature('leave_requests');
        }

        if ($subject->role === 'student') {
            return $authUser->canAccessStudentFeature('student_leave_requests')
                || $authUser->canAccessEmployeeFeature('leave_requests');
        }

        return false;
    }

    /**
     * Ensure the authenticated admin may manage this leave request's subject user.
     */
    private function assertCanManageLeaveRequestSubject(LeaveRequest $leaveRequest): void
    {
        $authUser = $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        if (! $this->userCanManageLeaveRequest($leaveRequest, $authUser)) {
            abort(403, 'You do not have permission to manage this leave request.');
        }
    }

    private function revertLeaveTimeFromDtr(LeaveRequest $leaveRequest, bool $force = false): void
    {
        $alreadyReverted = LeaveRequestLog::where('leave_request_id', $leaveRequest->id)
            ->where('action', 'leave_time_reverted')
            ->exists();
        if (! $force && $alreadyReverted) {
            return;
        }

        $hoursPerDay = 8.0;

        $didRevert = false;
        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = Dtr::where('user_id', $leaveRequest->user_id)
                ->whereDate('date', $date->toDateString())
                ->first();

            if (! $dtr) {
                continue;
            }

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $existingOffset = (float) ($dtr->offset_hours ?? 0);
            $newTotal = max($existingTotal - $hoursPerDay, 0);
            $dtr->total_hours = $newTotal;
            $dtr->offset_hours = max($existingOffset - $hoursPerDay, 0);
            $dtr->overtime_hours = \App\Support\DtrRecordHours::overtimeFromTotal($newTotal);
            $dtr->save();
            $didRevert = true;
        }

        if ($didRevert) {
            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'leave_time_reverted',
                'status_before' => 'approved',
                'status_after' => 'pending',
                'notes' => 'Reverted credited leave time from DTR during resubmission request.',
                'performed_by' => Auth::id(),
            ]);
        }
    }

    private function revertTravelTimeFromDtr(LeaveRequest $leaveRequest, float $hoursPerDay = 8.0, bool $force = false): void
    {
        $alreadyReverted = LeaveRequestLog::where('leave_request_id', $leaveRequest->id)
            ->where('action', 'travel_time_reverted')
            ->exists();
        if (! $force && $alreadyReverted) {
            return;
        }

        $didRevert = false;
        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = Dtr::where('user_id', $leaveRequest->user_id)
                ->whereDate('date', $date->toDateString())
                ->first();

            if (! $dtr) {
                continue;
            }

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $newTotal = max($existingTotal - $hoursPerDay, 0);
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = max($newTotal - 8.0, 0);
            $dtr->save();
            $didRevert = true;
        }

        if ($didRevert) {
            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'travel_time_reverted',
                'status_before' => 'approved',
                'status_after' => 'pending',
                'notes' => 'Reverted credited travel time from DTR during resubmission request.',
                'performed_by' => Auth::id(),
            ]);
        }
    }

    /**
     * Apply travel leave time to DTR records.
     * Each day gets custom hours (default 8.0) added to DTR with travel status.
     */
    private function applyTravelTimeToDtr(LeaveRequest $leaveRequest, float $hoursPerDay = 8.0): void
    {
        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = $this->findOrCreateDtrRecord(
                (int) $leaveRequest->user_id,
                $date->toDateString(),
                'travel'
            );

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $newTotal = $existingTotal + $hoursPerDay;
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = max($newTotal - 8.0, 0);

            $travelRemark = "Travel Leave ({$hoursPerDay}h)";
            $base = \App\Support\DtrApprovedLeaveRemark::stripApprovedLeaveLabels((string) ($dtr->remarks ?? ''));
            $dtr->remarks = $base !== '' ? $base.'; '.$travelRemark : $travelRemark;

            $dtr->status = 'travel';

            $dtr->save();

            // Recalculate weekly deficit after creating/updating DTR
            $this->calculateAndStoreWeeklyDeficit($leaveRequest->user_id, $date);
        }
    }

    /**
     * Apply vacation leave or sick leave time to DTR records.
     * Each approved day gets 8.0 hours automatically added.
     */
    private function applyOffsetTimeToDtr(LeaveRequest $leaveRequest): void
    {
        $totalOffsetHours = (float) $leaveRequest->offset_hours_needed;
        if ($totalOffsetHours <= 0) {
            return;
        }

        $dayCount = max(1, $this->leaveRequestInclusiveDayCount($leaveRequest));
        $offsetHoursPerDay = $totalOffsetHours / $dayCount;
        $offsetLabel = \App\Support\DtrApprovedLeaveRemark::offsetCategoryRemark();

        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = $this->findOrCreateDtrRecord(
                (int) $leaveRequest->user_id,
                $date->toDateString(),
                'on_leave'
            );

            \App\Support\DtrRecordHours::addOffset($dtr, $offsetHoursPerDay);

            $dtr->remarks = \App\Support\DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                (string) ($dtr->remarks ?? ''),
                $leaveRequest
            );

            if (empty($dtr->status) || $dtr->status === 'present') {
                $dtr->status = 'on_leave';
            }

            $dtr->save();

            $this->calculateAndStoreWeeklyDeficit($leaveRequest->user_id, $date);
        }
    }

    private function revertOffsetFromDtr(LeaveRequest $leaveRequest, bool $force = false, bool $createLog = true): void
    {
        $totalOffsetHours = (float) $leaveRequest->offset_hours_needed;
        if ($totalOffsetHours <= 0) {
            return;
        }

        $dayCount = max(1, $this->leaveRequestInclusiveDayCount($leaveRequest));
        $offsetHoursPerDay = $totalOffsetHours / $dayCount;
        $didRevert = false;

        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = Dtr::where('user_id', $leaveRequest->user_id)
                ->whereDate('date', $date->toDateString())
                ->first();

            if (! $dtr) {
                continue;
            }

            \App\Support\DtrRecordHours::subtractOffset($dtr, $offsetHoursPerDay);

            $existingRemarks = (string) ($dtr->remarks ?? '');
            if ($existingRemarks !== '') {
                $dtr->remarks = trim(preg_replace('/\s*\|\s*Leave:\s*Offset[^|]*/i', '', $existingRemarks) ?? $existingRemarks);
                $dtr->remarks = trim(preg_replace('/\s*\|\s*Offset:[^|]*/i', '', (string) $dtr->remarks) ?? $dtr->remarks);
                $dtr->remarks = trim(str_replace(['Approved: Offset', 'Approved Leave: Offset', 'Leave: Offset', 'Offset: Offset'], '', (string) $dtr->remarks));
            }

            $dtr->save();
            $didRevert = true;
        }

        if ($didRevert && $createLog) {
            LeaveRequestLog::create([
                'leave_request_id' => $leaveRequest->id,
                'action' => 'offset_time_reverted',
                'status_before' => 'approved',
                'status_after' => 'pending',
                'notes' => 'Reverted credited offset time from DTR during resubmission request.',
                'performed_by' => Auth::id(),
            ]);
        }
    }

    /**
     * Net overtime hours available for an employee (approved OT leave minus approved offsets).
     */
    private function employeeOvertimeBalanceHours(int $userId, ?Carbon $asOf = null): float
    {
        $today = $asOf?->copy() ?? Carbon::today();

        $overtimeFromLeavesMinutes = 0;
        $approvedOvertimeRequests = LeaveRequest::where('user_id', $userId)
            ->where('type', 'overtime')
            ->where('status', 'approved')
            ->countedInOvertimeBalance($today)
            ->get();

        foreach ($approvedOvertimeRequests as $otRequest) {
            $raw = $otRequest->reason ?? '';
            if (preg_match('/Total Overtime Hours:\s*([0-9]{1,4}:[0-9]{2})/', $raw, $m)) {
                [$h, $mPart] = array_map('intval', explode(':', $m[1]));
                $overtimeFromLeavesMinutes += $h * 60 + $mPart;
            }
        }

        $offsetMinutes = 0;
        $approvedOffsetRequests = LeaveRequest::where('user_id', $userId)
            ->where('type', 'offset')
            ->where('status', 'approved')
            ->get();

        foreach ($approvedOffsetRequests as $offsetRequest) {
            $offsetMinutes += (int) round(((float) $offsetRequest->offset_hours_needed) * 60);
        }

        return ($overtimeFromLeavesMinutes - $offsetMinutes) / 60;
    }

    private function applyLeaveTimeToDtr(LeaveRequest $leaveRequest): void
    {
        foreach ($this->iterateLeaveRequestDates($leaveRequest) as $date) {
            $dtr = $this->findOrCreateDtrRecord(
                (int) $leaveRequest->user_id,
                $date->toDateString(),
                'on_leave'
            );

            $existingTotal = (float) ($dtr->total_hours ?? 0);
            $existingOffset = (float) ($dtr->offset_hours ?? 0);
            $leaveCredit = 8.0;
            $dtr->offset_hours = $existingOffset + $leaveCredit;
            $newTotal = $existingTotal + $leaveCredit;
            $dtr->total_hours = $newTotal;
            $dtr->overtime_hours = \App\Support\DtrRecordHours::overtimeFromTotal($newTotal);

            $dtr->remarks = \App\Support\DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                (string) ($dtr->remarks ?? ''),
                $leaveRequest
            );

            if (empty($dtr->status)) {
                $dtr->status = 'on_leave';
            }

            $dtr->save();

            // Recalculate weekly deficit after creating/updating DTR
            $this->calculateAndStoreWeeklyDeficit($leaveRequest->user_id, $date);
        }
    }

    /**
     * Calculate and store weekly deficit for a user on a specific date.
     * This matches the logic from DtrController for consistency.
     */
    private function calculateAndStoreWeeklyDeficit(int $userId, Carbon $date): void
    {
        try {
            // Get the week start and end dates (ISO week)
            $weekStart = $date->copy()->startOfWeek();
            $weekEnd = $date->copy()->endOfWeek();
            $today = Carbon::today();

            // Don't calculate deficit for current week (week hasn't ended yet)
            if ($today->lte($weekEnd)) {
                // Current week - don't store deficit
                return;
            }

            // Get all DTR records for this user in this week, excluding future dates
            $weeklyDtrs = Dtr::where('user_id', $userId)
                ->whereDate('date', '>=', $weekStart->toDateString())
                ->whereDate('date', '<=', $weekEnd->toDateString())
                ->whereDate('date', '<=', $today->toDateString()) // Exclude future dates
                ->get();

            // Calculate weekly total hours (only from past and today, not future)
            $weeklyTotalHours = $weeklyDtrs->sum('total_hours');

            // Calculate deficit: 40:00 (2400 minutes) - weekly total
            $weeklyBaseHours = 40.0; // 40 hours = 40:00
            $deficitHours = max(0, $weeklyBaseHours - $weeklyTotalHours);

            // Store or update deficit record (only for completed weeks with actual deficit)
            // If there's no deficit, delete any existing deficit record for this week
            if ($deficitHours > 0) {
                DtrDeficit::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'week_start_date' => $weekStart->toDateString(),
                        'week_end_date' => $weekEnd->toDateString(),
                    ],
                    [
                        'deficit_hours' => $deficitHours,
                        'is_applied' => true,
                    ]
                );
            } else {
                // No deficit - delete any existing deficit record for this week
                DtrDeficit::where('user_id', $userId)
                    ->where('week_start_date', $weekStart->toDateString())
                    ->where('week_end_date', $weekEnd->toDateString())
                    ->delete();
            }
        } catch (\Exception $e) {
            Log::error('Failed to calculate weekly deficit', [
                'user_id' => $userId,
                'date' => $date->toDateString(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Find or create a DTR record safely under unique(user_id,date).
     */
    private function findOrCreateDtrRecord(int $userId, string $date, string $defaultStatus = 'present'): Dtr
    {
        $existing = Dtr::where('user_id', $userId)
            ->whereDate('date', $date)
            ->first();
        if ($existing) {
            return $existing;
        }

        try {
            return Dtr::create([
                'user_id' => $userId,
                'date' => $date,
                'status' => $defaultStatus,
                'total_hours' => 0,
                'overtime_hours' => 0,
            ]);
        } catch (QueryException $e) {
            if (! $this->isDtrUniqueConstraintError($e)) {
                throw $e;
            }

            $existing = Dtr::where('user_id', $userId)
                ->whereDate('date', $date)
                ->first();
            if ($existing) {
                return $existing;
            }

            throw $e;
        }
    }

    private function isDtrUniqueConstraintError(QueryException $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, 'dtrs.user_id, dtrs.date')
            || str_contains($msg, 'UNIQUE constraint failed');
    }

    /**
     * Parse HH:MM into total minutes (admin calendar filing — mirrors user leave form).
     */
    private function parseHourMinuteToMinutesForAdminFiling(string $text): int
    {
        $text = trim($text);
        if (! preg_match('/^(\d{1,3}):(\d{2})$/', $text, $m)) {
            return 0;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($min < 0 || $min > 59) {
            return 0;
        }

        return $h * 60 + $min;
    }

    /**
     * Build stored reason text for admin-filed employee leave (same structure as employee-side forms).
     */
    private function buildReasonStringForAdminFiledEmployeeLeave(array $validated, ?Request $request = null): string
    {
        $type = $validated['type'];
        $reasonToStore = trim((string) ($validated['reason'] ?? ''));

        if ($type === 'overtime') {
            $overtimeHours = trim((string) ($validated['overtime_hours'] ?? ''));
            if ($overtimeHours !== '' && preg_match('/^(\d{1,4}):(\d{2})$/', $overtimeHours, $parts)) {
                $overtimeHours = sprintf('%02d:%02d', (int) $parts[1], (int) $parts[2]);
            } elseif ($overtimeHours === '') {
                $overtimeHours = '00:00';
            }

            $overtimeDates = trim((string) ($validated['overtime_dates'] ?? ''));
            if ($overtimeDates === '') {
                $startLabel = Carbon::parse($validated['start_date'])->format('M d, Y');
                $endLabel = ! empty($validated['end_date'])
                    ? Carbon::parse($validated['end_date'])->format('M d, Y')
                    : $startLabel;
                $overtimeDates = $startLabel === $endLabel ? $startLabel : $startLabel.' – '.$endLabel;
            }

            $details = "Overtime Request Details:\n";
            $workTypeLabel = LeaveRequest::overtimeWorkTypeLabel($validated['overtime_work_type'] ?? null);
            if ($workTypeLabel !== null) {
                $details .= 'Overtime Type: '.$workTypeLabel."\n";
            }
            $details .= 'Total Overtime Hours: '.$overtimeHours."\n";
            $details .= 'Overtime Dates: '.$overtimeDates."\n";

            $overtimeTasks = trim((string) ($validated['overtime_tasks'] ?? ''));
            if ($overtimeTasks !== '') {
                $details .= "Tasks / ClickUp Links:\n".$overtimeTasks."\n";
            }

            if ($reasonToStore !== '') {
                $details .= "\nAdditional Explanation:\n".$reasonToStore;
            } elseif ($request && $this->requestHasSupportingDocumentUploads($request)) {
                $details .= "\nAdditional Explanation:\nFiled by admin via Leave Calendar.";
            }

            return $details;
        }

        if ($type === 'work_from_home') {
            $modeLabel = ($validated['wfh_mode'] ?? '') === 'request_to_be_excused'
                ? 'Request to be excused'
                : 'Working remotely';

            $details = "Work From Home Request Details:\n";
            $details .= 'Mode: '.$modeLabel."\n";
            $details .= 'Remote Address: '.($validated['wfh_address'] ?? '')."\n";
            $details .= 'Work Dates: '.($validated['start_date'] ?? '').' to '.($validated['end_date'] ?? $validated['start_date'])."\n";
            $details .= "Tasks / ClickUp Links:\n".($validated['wfh_tasks'] ?? '')."\n";
            if ($reasonToStore !== '') {
                $details .= "\nAdditional Explanation:\n".$reasonToStore;
            }

            return $details;
        }

        if ($type === 'offset') {
            $startDate = Carbon::parse($validated['start_date']);
            $endDate = $validated['end_date']
                ? Carbon::parse($validated['end_date'])
                : $startDate;
            $days = $startDate->diffInDays($endDate) + 1;

            $offsetText = trim((string) ($validated['offset_hours'] ?? ''));
            if ($offsetText !== '') {
                $offsetHours = $offsetText;
            } else {
                $totalHours = $days * 8;
                $offsetHours = sprintf('%02d:00', $totalHours);
            }

            $details = "Offset Request Details:\n";
            $details .= 'Duration: '.$days.' '.($days === 1 ? 'day' : 'days')."\n";
            $details .= 'Hours to Deduct: '.$offsetHours."\n";
            if ($reasonToStore !== '') {
                $details .= "\nReason:\n".$reasonToStore;
            }

            return $details;
        }

        if ($type === 'travel') {
            return 'Location of travel: '.$reasonToStore;
        }

        return $reasonToStore;
    }

    private function requestHasSupportingDocumentUploads(Request $request): bool
    {
        $files = $request->file('supporting_documents', []);

        return is_array($files) && collect($files)->filter()->isNotEmpty();
    }

    /**
     * @return array{0: list<string>, 1: string|null}
     */
    private function storeSupportingDocumentsFromRequest(Request $request): array
    {
        $paths = [];
        $supportDir = 'leave-supporting-docs';
        $assetDisk = 'digitalocean';
        $doConfigured = ! empty(env('DIGITALOCEAN_SPACES_KEY') ?: env('DO_SPACES_KEY'))
            && ! empty(env('DIGITALOCEAN_SPACES_SECRET') ?: env('DO_SPACES_SECRET'))
            && ! empty(env('DIGITALOCEAN_SPACES_BUCKET') ?: env('DO_SPACES_BUCKET'));

        if ($doConfigured) {
            $assetRoot = trim(env('DIGITALOCEAN_SPACES_ROOT_PATH', ''), '/');
            $supportDir = $assetRoot ? $assetRoot.'/'.$supportDir : $supportDir;
        }

        $disk = $doConfigured ? $assetDisk : config('filesystems.default', 'local');
        $files = $request->file('supporting_documents', []);

        foreach ($files as $file) {
            try {
                $storedPath = $file->store($supportDir, $disk);
                if ($storedPath) {
                    $paths[] = $storedPath;
                }
            } catch (\Throwable $e) {
                Log::warning('Admin-filed leave request supporting document store failed, skipping file', [
                    'error' => $e->getMessage(),
                    'disk' => $disk,
                ]);
            }
        }

        return [$paths, $paths[0] ?? null];
    }

    private function formatLeaveDateForAdminLog(Carbon $date): string
    {
        return $date->format('M j, Y');
    }

    /**
     * Trim reviewer notes for leave status emails; return null when empty so the template can omit the section.
     */
    private function normalizedLeaveRequestMailNotes(?string $notes): ?string
    {
        $trimmed = trim((string) ($notes ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Inclusive day count for a leave request (start through end).
     */
    private function leaveRequestInclusiveDayCount(LeaveRequest $leaveRequest): int|float
    {
        if ($leaveRequest->type === \App\Support\LeaveCreditsConvertToCash::TYPE) {
            return \App\Support\LeaveCreditsConvertToCash::daysForRequest($leaveRequest);
        }

        $start = Carbon::parse($leaveRequest->start_date)->startOfDay();
        $end = $leaveRequest->end_date
            ? Carbon::parse($leaveRequest->end_date)->startOfDay()
            : $start->copy();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return (int) $start->diffInDays($end) + 1;
    }

    /**
     * Iterate each calendar day in a leave request, capped to avoid memory exhaustion.
     *
     * @return \Generator<int, Carbon>
     */
    private function iterateLeaveRequestDates(LeaveRequest $leaveRequest): \Generator
    {
        $start = Carbon::parse($leaveRequest->start_date)->startOfDay();
        $end = $leaveRequest->end_date
            ? Carbon::parse($leaveRequest->end_date)->startOfDay()
            : $start->copy();

        if ($end->lt($start)) {
            [$start, $end] = [$end->copy(), $start];
        }

        if ($this->leaveRequestInclusiveDayCount($leaveRequest) > self::MAX_LEAVE_DTR_DAYS_PER_REQUEST) {
            Log::warning('Leave request date span exceeds DTR processing limit; capping days processed.', [
                'leave_request_id' => $leaveRequest->id,
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ]);
            $end = $start->copy()->addDays(self::MAX_LEAVE_DTR_DAYS_PER_REQUEST - 1);
        }

        foreach (CarbonPeriod::create($start, $end) as $date) {
            // Paternity Leave: weekends inside the range are not leave days (no DTR credit).
            if (! \App\Support\ParentalLeave::countsDate($leaveRequest->type, $date)) {
                continue;
            }

            yield $date;
        }
    }

    /**
     * Sum approved leave days for balance display without loading full models.
     *
     * @param  string|list<string>  $types
     */
    private function sumApprovedLeaveDaysForUser(int $userId, string|array $types, int $year): float
    {
        $types = is_array($types) ? $types : [$types];

        return (float) LeaveRequest::query()
            ->where('user_id', $userId)
            ->whereIn('type', $types)
            ->where('status', 'approved')
            ->chargedToLeaveCreditYear($year)
            ->get(['start_date', 'end_date', 'type', 'reason'])
            ->sum(fn (LeaveRequest $request) => min(
                (float) $this->leaveRequestInclusiveDayCount($request),
                (float) self::MAX_LEAVE_DTR_DAYS_PER_REQUEST
            ));
    }

    /**
     * Delete a leave request that was filed by an admin.
     */
    public function destroy(LeaveRequest $leaveRequest)
    {
        $this->assertCanAccessEmployeeLeaveRequest($leaveRequest);

        // Check if this request was filed by an admin
        $filedByAdminLog = $leaveRequest->logs()
            ->where('action', 'filed_by_admin')
            ->first();

        if (! $filedByAdminLog) {
            return redirect($this->adminLeaveRequestListUrl($leaveRequest))
                ->with('error', 'This leave request cannot be deleted. Only requests filed by admins can be deleted.');
        }

        // Check if the current admin is the one who filed it
        if ($filedByAdminLog->performed_by !== Auth::id()) {
            return redirect($this->adminLeaveRequestListUrl($leaveRequest))
                ->with('error', 'You can only delete leave requests that you filed.');
        }

        // Delete the leave request (logs will be cascade deleted)
        $leaveRequest->delete();

        return redirect($this->adminLeaveRequestListUrl($leaveRequest))
            ->with('success', 'Leave request deleted successfully.');
    }

    /**
     * Preview leave/WFH balance impact before admin approves an employee request.
     *
     * @param  array<string, mixed>  $balances
     * @return array<string, mixed>|null
     */
    private function employeeApproveBalanceImpact(LeaveRequest $leaveRequest, array $balances): ?array
    {
        if ($leaveRequest->user?->role !== 'employee') {
            return null;
        }

        if (! $leaveRequest->isPending() && $leaveRequest->status !== 'for_more_verification') {
            return null;
        }

        $requestDays = (float) $leaveRequest->days;

        if (in_array($leaveRequest->type, ['vacation_leave', 'sick_leave', 'leave', 'leave_credits_convert_to_cash'], true)) {
            $requestTypeLabel = LeaveRequest::labelForType($leaveRequest->type);
            $allowance = (float) ($balances['leave']['allowance'] ?? 0);
            $used = (float) ($balances['leave']['used'] ?? 0);
            $remainingBefore = $allowance - $used;
            $remainingAfter = $remainingBefore - $requestDays;

            if ($remainingAfter >= 0) {
                return null;
            }

            $shortfall = abs($remainingAfter);

            return [
                'kind' => 'leave_negative',
                'label' => 'Leave Credits',
                'request_type_label' => $requestTypeLabel,
                'request_days' => $requestDays,
                'remaining_before' => round($remainingBefore, 2),
                'remaining_after' => round($remainingAfter, 2),
                'shortfall' => round($shortfall, 2),
                'carryover_debt' => 0.0,
                'warning' => sprintf(
                    'Approving this %s request (%.2f day(s)) will put the employee on a negative Leave Credits balance (%.2f remaining now → %.2f after approval, short by %.2f day(s)). Continue anyway?',
                    $requestTypeLabel,
                    $requestDays,
                    $remainingBefore,
                    $remainingAfter,
                    $shortfall
                ),
            ];
        }

        if ($leaveRequest->type !== 'work_from_home') {
            return null;
        }

        $wfh = $balances['work_from_home'] ?? null;
        if (! is_array($wfh)) {
            return null;
        }

        $allowance = (float) ($wfh['allowance'] ?? WorkFromHomeQuota::monthlyAllowanceDays());
        $used = (float) ($wfh['used'] ?? 0);
        $carryoverDebt = (float) ($wfh['carryover_debt'] ?? 0);
        $remainingBefore = (float) ($wfh['remaining'] ?? max($allowance - $used - $carryoverDebt, 0));
        $monthLabel = (string) ($wfh['month_label'] ?? 'this month');
        $isAdminFiled = WorkFromHomeQuota::isAdminFiledRequest($leaveRequest);

        $start = $leaveRequest->start_date?->copy()->startOfDay();
        $end = ($leaveRequest->end_date ?? $leaveRequest->start_date)?->copy()->startOfDay();
        $neededInMonth = $requestDays;
        if ($start && $end) {
            $neededByMonth = WorkFromHomeQuota::daysPerMonthForRange($start, $end);
            $monthKey = sprintf('%04d-%02d', (int) ($wfh['year'] ?? $start->year), (int) ($wfh['month'] ?? $start->month));
            $neededInMonth = (float) ($neededByMonth[$monthKey] ?? $requestDays);
        }

        $rawAfter = $allowance - $used - $carryoverDebt - $neededInMonth;
        $exceeds = $neededInMonth > $remainingBefore;
        $willCreateCarryover = $isAdminFiled && $rawAfter < 0;

        if (! $exceeds && ! $willCreateCarryover && $carryoverDebt <= 0) {
            return null;
        }

        // Prompt when approving would exceed remaining, create carryover, or current month already has carryover debt affecting this request.
        if (! $exceeds && ! $willCreateCarryover && $carryoverDebt > 0 && $neededInMonth <= $remainingBefore) {
            // Still warn about existing carryover reducing available balance.
            return [
                'kind' => 'wfh_carryover',
                'label' => 'Work From Home',
                'request_days' => $neededInMonth,
                'remaining_before' => round($remainingBefore, 2),
                'remaining_after' => round(max($remainingBefore - $neededInMonth, 0), 2),
                'shortfall' => 0.0,
                'carryover_debt' => round($carryoverDebt, 2),
                'month_label' => $monthLabel,
                'admin_filed' => $isAdminFiled,
                'warning' => sprintf(
                    'This employee has %.0f WFH day(s) of carryover debt from admin-filed WFH last month reducing the %s balance. Approving this request uses %.0f of the %.0f day(s) remaining. Continue?',
                    $carryoverDebt,
                    $monthLabel,
                    $neededInMonth,
                    $remainingBefore
                ),
            ];
        }

        if ($willCreateCarryover) {
            $carryoverNext = abs(min($rawAfter, 0));

            return [
                'kind' => 'wfh_carryover_create',
                'label' => 'Work From Home',
                'request_days' => $neededInMonth,
                'remaining_before' => round($remainingBefore, 2),
                'remaining_after' => round($rawAfter, 2),
                'shortfall' => round(max($neededInMonth - $remainingBefore, 0), 2),
                'carryover_debt' => round($carryoverDebt, 2),
                'carryover_next' => round($carryoverNext, 2),
                'month_label' => $monthLabel,
                'admin_filed' => true,
                'warning' => sprintf(
                    'Approving this admin-filed WFH request exceeds the %s allowance and will create about %.0f day(s) of carryover debt against next month\'s WFH balance (remaining now %.0f, request %.0f day(s)). Continue anyway?',
                    $monthLabel,
                    $carryoverNext,
                    $remainingBefore,
                    $neededInMonth
                ),
            ];
        }

        if ($exceeds) {
            $shortfall = max($neededInMonth - $remainingBefore, 0);
            $carryoverNote = $carryoverDebt > 0
                ? sprintf(' Current remaining already includes %.0f day(s) deducted as carryover from last month.', $carryoverDebt)
                : '';

            return [
                'kind' => 'wfh_negative',
                'label' => 'Work From Home',
                'request_days' => $neededInMonth,
                'remaining_before' => round($remainingBefore, 2),
                'remaining_after' => round($remainingBefore - $neededInMonth, 2),
                'shortfall' => round($shortfall, 2),
                'carryover_debt' => round($carryoverDebt, 2),
                'month_label' => $monthLabel,
                'admin_filed' => $isAdminFiled,
                'blocked' => ! $isAdminFiled,
                'warning' => sprintf(
                    'Approving this WFH request needs %.0f day(s) but only %.0f day(s) remain for %s (short by %.0f).%s Continue anyway?',
                    $neededInMonth,
                    $remainingBefore,
                    $monthLabel,
                    $shortfall,
                    $carryoverNote
                ),
            ];
        }

        return null;
    }

    /**
     * Merit / absence violation snapshot for the leave-request Student Time Summary panel.
     *
     * @return array<string, mixed>
     */
    private function studentMeritSummaryForLeaveShow(User $student, LeaveRequest $leaveRequest): array
    {
        $details = StudentViolationCounter::detailsForUser($student);
        $breakdown = $details['breakdown'] ?? StudentViolationCounter::composeBreakdown(0, 0, 0);
        $absence = $details['absence'] ?? [
            'allowable' => 0,
            'approved_days' => 0,
            'remaining_balance' => 0,
            'days_over_balance' => 0,
            'excess_merits' => 0,
        ];
        $thresholds = $details['thresholds'] ?? StudentMeritNoticeSettings::thresholds();
        $notices = $details['notices'] ?? [];

        $total = (int) ($breakdown['total'] ?? 0);
        $warningAt = (int) ($thresholds['warning'] ?? 1);
        $finalAt = (int) ($thresholds['final'] ?? 3);

        $undertimeFilings = (int) ($details['undertime_filing_count'] ?? 0);
        $perMerit = (int) ($details['undertime_filings_per_merit'] ?? StudentViolationCounter::UNDERTIME_FILINGS_PER_MERIT);
        $undertimeProgress = $perMerit > 0 ? ($undertimeFilings % $perMerit) : 0;
        $filingsUntilNextUndertimeMerit = $perMerit > 0 ? ($perMerit - $undertimeProgress) : 0;
        if ($undertimeProgress === 0 && $undertimeFilings > 0) {
            // Just completed a full cycle; next merit needs a fresh set of filings.
            $filingsUntilNextUndertimeMerit = $perMerit;
        } elseif ($undertimeFilings === 0) {
            $filingsUntilNextUndertimeMerit = $perMerit;
        }

        $statusKey = 'clear';
        $statusLabel = 'No merits on record';
        $statusHint = 'Below the rules-violation warning threshold.';

        if ($total >= $finalAt) {
            $statusKey = 'final';
            $statusLabel = 'Final notice threshold reached';
            $statusHint = "Total merits ({$total}) meet or exceed the final notice threshold ({$finalAt}).";
        } elseif ($total >= $warningAt) {
            $statusKey = 'warning';
            $statusLabel = 'Rules violation warning threshold reached';
            $untilFinal = max(0, $finalAt - $total);
            $statusHint = $untilFinal > 0
                ? "{$untilFinal} more merit(s) until final notice (at {$finalAt})."
                : "At final notice threshold ({$finalAt}).";
        } elseif ($total > 0) {
            $statusKey = 'active';
            $statusLabel = 'Merits on record';
            $untilWarning = max(0, $warningAt - $total);
            $statusHint = $untilWarning > 0
                ? "{$untilWarning} more merit(s) until rules violation warning (at {$warningAt})."
                : "At warning threshold ({$warningAt}).";
        } else {
            $untilWarning = max(0, $warningAt - $total);
            $statusHint = $untilWarning > 0
                ? "{$untilWarning} merit(s) until rules violation warning (at {$warningAt})."
                : "At warning threshold ({$warningAt}).";
        }

        $projection = null;
        $isPendingLike = $leaveRequest->isPending() || $leaveRequest->status === 'for_more_verification';
        $countsTowardAbsence = $leaveRequest->type === 'absent'
            && ! $leaveRequest->admin_officially_excused
            && ! $leaveRequest->wasFiledByTeacher();

        if ($isPendingLike && $countsTowardAbsence) {
            $requestDays = (int) $leaveRequest->days;
            $projectedApprovedDays = (int) ($absence['approved_days'] ?? 0) + $requestDays;
            $allowable = (float) ($absence['allowable'] ?? 0);
            $projectedRemaining = max($allowable - $projectedApprovedDays, 0);
            $currentExcess = (int) ($absence['excess_merits'] ?? 0);
            $projectedExcess = StudentViolationCounter::excessAbsenceMerits($projectedApprovedDays, $allowable);
            $addedExcessMerits = max(0, $projectedExcess - $currentExcess);
            $projectedTotal = $total + $addedExcessMerits;

            $projection = [
                'request_days' => $requestDays,
                'approved_days_after' => $projectedApprovedDays,
                'remaining_balance_after' => round($projectedRemaining, 2),
                'excess_merits_after' => $projectedExcess,
                'added_excess_merits' => $addedExcessMerits,
                'total_merits_after' => $projectedTotal,
                'hits_warning' => $total < $warningAt && $projectedTotal >= $warningAt,
                'hits_final' => $total < $finalAt && $projectedTotal >= $finalAt,
                'uses_remaining_balance' => $requestDays > 0 && $requestDays <= (float) ($absence['remaining_balance'] ?? 0),
            ];
        }

        return [
            'breakdown' => $breakdown,
            'total' => $total,
            'absence' => $absence,
            'thresholds' => [
                'warning' => $warningAt,
                'final' => $finalAt,
            ],
            'undertime' => [
                'filing_count' => $undertimeFilings,
                'filings_per_merit' => $perMerit,
                'progress_in_cycle' => $undertimeProgress,
                'filings_until_next_merit' => $filingsUntilNextUndertimeMerit,
                'merits' => (int) ($breakdown['undertime'] ?? 0),
            ],
            'status' => [
                'key' => $statusKey,
                'label' => $statusLabel,
                'hint' => $statusHint,
            ],
            'notices' => [
                'rules_warning' => (bool) ($notices['rules_warning'] ?? false),
                'final_notice' => (bool) ($notices['final_notice'] ?? false),
                'student_terminated' => (bool) ($notices['student_terminated'] ?? false),
            ],
            'projection' => $projection,
        ];
    }

    /**
     * @return array{url: string, label: string}
     */
    private function adminLeaveRequestBackLink(Request $request, LeaveRequest $leaveRequest): array
    {
        $return = $request->query('return');
        if (is_string($return) && str_starts_with($return, '/admin/')) {
            return [
                'url' => $return,
                'label' => 'Back to List',
            ];
        }

        $from = $request->query('from');

        if ($from === 'student-calendar') {
            return [
                'url' => url('/admin/student-leave-calendar'),
                'label' => 'Back to Student Leave Calendar',
            ];
        }

        if ($from === 'student' || ($leaveRequest->user?->role === 'student' && $from !== 'employee')) {
            return [
                'url' => route('admin.student-leave-requests.index'),
                'label' => 'Back to Student Leave Requests',
            ];
        }

        return [
            'url' => route('admin.leave-requests.index'),
            'label' => 'Back to Employee Leave Requests',
        ];
    }

    private function adminLeaveRequestShowUrl(LeaveRequest $leaveRequest): string
    {
        $params = array_filter([
            'from' => request()->input('from') ?? request()->query('from'),
            'return' => request()->input('return') ?? request()->query('return'),
        ], fn ($value) => $value !== null && $value !== '');

        $url = route('admin.leave-requests.show', $leaveRequest);

        return $params === [] ? $url : $url.'?'.http_build_query($params);
    }

    private function redirectToAdminLeaveRequestShow(LeaveRequest $leaveRequest): \Illuminate\Http\RedirectResponse
    {
        return redirect($this->adminLeaveRequestShowUrl($leaveRequest));
    }

    private function adminLeaveRequestListUrl(LeaveRequest $leaveRequest): string
    {
        $return = request()->input('return') ?? request()->query('return');
        if (is_string($return) && str_starts_with($return, '/admin/')) {
            $path = parse_url($return, PHP_URL_PATH) ?? '';

            if (in_array($path, ['/admin/student-leave-requests', '/admin/student-leave-calendar'], true)) {
                return $return;
            }
        }

        $from = request()->input('from') ?? request()->query('from');
        if ($from === 'student' || $from === 'student-calendar' || $leaveRequest->user?->role === 'student') {
            return route('admin.student-leave-requests.index');
        }

        return route('admin.leave-requests.index');
    }
}
