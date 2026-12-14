<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Helpers\TimeExtraction;
use App\Helpers\SmartTimeParser;
use App\Models\Dtr;
use App\Models\DtrDeficit;
use App\Models\DtrHoliday;
use App\Models\DtrHolidayExclusion;
use App\Models\User;
use App\Models\University;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Services\StudentOjtPostCompletionService;
use App\Support\DtrAddedTimeFromRemarks;
use App\Support\DtrApprovedLeaveRemark;
use App\Support\DtrHolidayCalendar;
use App\Support\DtrRecordHours;
use App\Support\RequestQueryInteger;
use App\Support\UserRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Barryvdh\DomPDF\Facade\Pdf;

class DtrController extends Controller
{
    /**
     * Display a listing of all employee time records.
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $lazyMonthBrowsing = !$request->filled('date_from') && !$request->filled('date_to');
        $browseMonth = null;
        if ($lazyMonthBrowsing) {
            $browseMonthInput = (string) $request->input('browse_month', '');
            try {
                $browseMonth = $browseMonthInput !== ''
                    ? Carbon::createFromFormat('Y-m', $browseMonthInput)->startOfMonth()
                    : Carbon::today()->startOfMonth();
            } catch (\Throwable $e) {
                $browseMonth = Carbon::today()->startOfMonth();
            }
        }

        $query = Dtr::with('user')
            ->whereHas('user', function ($q) {
                $q->whereIn('role', UserRoles::EMPLOYEE_DTR);
            });

        // Apply department restrictions if user has Employee Management with restrictions
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                // User has department restrictions - only show allowed departments
                $query->whereHas('user', function($q) use ($allowedDepartmentIds) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                });
            }
            // If $allowedDepartmentIds is null, user can see all departments (no restrictions)
        }

        // Filter by department (user-selected filter)
        if ($request->filled('department_id')) {
            $selectedDeptId = $request->department_id;
            // Only apply if user can manage this department
            if ($user->canManageDepartment($selectedDeptId)) {
                $query->whereHas('user', function($q) use ($selectedDeptId) {
                    $q->where('department_id', $selectedDeptId);
                });
            }
        }

        // Filter by employee
        $filterEmployeeId = RequestQueryInteger::positiveInt($request, 'employee_id');
        if ($filterEmployeeId !== null) {
            $query->where('user_id', $filterEmployeeId);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }
        if ($lazyMonthBrowsing && $browseMonth) {
            $currentMonthEnd = Carbon::today()->startOfMonth()->endOfMonth();
            $query->whereBetween('date', [
                $browseMonth->copy()->startOfMonth()->toDateString(),
                $currentMonthEnd->toDateString(),
            ]);
        }

        // Filter by status
        $selectedStatus = null;
        if ($request->filled('status')) {
            $selectedStatus = (string) $request->status;
            $query->where('status', $request->status);
        }

        // Get employees for filter dropdown (only employees, respecting department restrictions)
        $employeesQuery = User::employeeDtrSubjects()
            ->where('is_active', true);

        // Apply department restrictions to employee list
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $employeesQuery->whereIn('department_id', $allowedDepartmentIds);
            }
        }

        // Keep employee seed list in sync with active filters
        if ($request->filled('department_id')) {
            $selectedDeptId = $request->department_id;
            if ($user->canManageDepartment($selectedDeptId)) {
                $employeesQuery->where('department_id', $selectedDeptId);
            }
        }
        if ($filterEmployeeId !== null) {
            $employeesQuery->where('id', $filterEmployeeId);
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

        $dtrs = $query->orderBy('date', 'desc')
            ->orderBy('user_id')
            ->get();

        // Approved overtime from leave requests (only count approved overtime requests)
        $dateFrom = $request->filled('date_from') ? Carbon::parse($request->date_from) : ($dtrs->min('date') ? $dtrs->min('date')->copy() : null);
        $dateTo = $request->filled('date_to') ? Carbon::parse($request->date_to) : ($dtrs->max('date') ? $dtrs->max('date')->copy() : null);

        if ($lazyMonthBrowsing && $browseMonth) {
            $dateFrom = $browseMonth->copy()->startOfMonth();
            $dateTo = Carbon::today()->startOfMonth()->endOfMonth();
        }

        // Ensure a concrete range exists so Time Records can still show full weeks
        // (including HOLIDAY/ABSENT rows) even when base DTR data is empty.
        if ($dateFrom && !$dateTo) {
            $dateTo = $dateFrom->copy();
        } elseif (!$dateFrom && $dateTo) {
            $dateFrom = $dateTo->copy();
        } elseif (!$dateFrom && !$dateTo) {
            $dateFrom = Carbon::today()->startOfWeek();
            $dateTo = Carbon::today()->endOfWeek();
        }

        if ($dateFrom && $dateTo && $dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        // Align to full week boundaries so every date in the displayed weeks
        // can be represented (via real or synthetic rows).
        // Skip this in month-browsing mode to avoid spilling into adjacent months.
        if ($dateFrom && $dateTo && !$lazyMonthBrowsing) {
            $dateFrom = $dateFrom->copy()->startOfWeek();
            $dateTo = $dateTo->copy()->endOfWeek();
        }

        // Calculate overtime from Total Hours (hours above 8:00 per day)
        foreach ($dtrs as $dtr) {
            $totalHours = (float) ($dtr->total_hours ?? 0);
            // Overtime is calculated as hours above 8:00 per day
            $dtr->overtime_hours = max(0, $totalHours - 8.0);
        }

        // Automatically add DTR records for approved leave requests (excluding overtime)
        if ($dateFrom && $dateTo) {
            // Use all employees in current scope (not only those already having DTR rows)
            $employeeIds = $employees->pluck('id')->unique()->values();
            $approvedLeaves = LeaveRequest::with('user')
                ->whereIn('user_id', $employeeIds)
                ->where('status', 'approved')
                ->where('type', '!=', 'overtime') // Exclude overtime type
                ->coveringCalendarDays() // Convert to Cash has no leave dates: never placed on the DTR
                ->whereDate('start_date', '<=', $dateTo->toDateString())
                ->where(function ($q) use ($dateFrom) {
                    $q->whereNull('end_date')
                      ->orWhereDate('end_date', '>=', $dateFrom->toDateString());
                })
                ->orderBy('reviewed_at')
                ->orderBy('updated_at')
                ->orderBy('id')
                ->get();

            // Create a map of existing DTRs by user_id and date for quick lookup
            $dtrMap = [];
            foreach ($dtrs as $dtr) {
                $dateKey = $dtr->date->format('Y-m-d');
                $dtrMap[$dtr->user_id][$dateKey] = $dtr;
            }

            $leaveEntries = collect();
            foreach ($approvedLeaves as $leave) {
                $start = Carbon::parse($leave->start_date);
                $end = $leave->end_date ? Carbon::parse($leave->end_date) : $start->copy();
                $period = new \Carbon\CarbonPeriod($start, $end);
                $approvedTypeRemark = DtrApprovedLeaveRemark::storedRemark(
                    (string) $leave->type,
                    $leave->type_label ?? null
                );

                foreach ($period as $day) {
                    if ($day->lt($dateFrom) || $day->gt($dateTo)) {
                        continue;
                    }
                    // Paternity Leave: weekends inside the range are not leave days.
                    if (! \App\Support\ParentalLeave::countsDate($leave->type, $day)) {
                        continue;
                    }

                    $dateKey = $day->format('Y-m-d');
                    $existingDtr = $dtrMap[$leave->user_id][$dateKey] ?? null;

                    if ($leave->type === 'vacation_leave' || $leave->type === 'sick_leave' || \App\Support\ParentalLeave::isType($leave->type)) {
                        // Vacation/Sick/Maternity/Paternity Leave: 08:00 in Leave column (offset_hours), not Hubstaff
                        if (!$existingDtr) {
                            // Persist so it consistently appears in DTR listings/exports
                            $entry = Dtr::firstOrCreate(
                                [
                                    'user_id' => $leave->user_id,
                                    'date' => $day->copy(),
                                ],
                                [
                                    'offset_hours' => 8.0,
                                    'total_hours' => 8.0,
                                    'overtime_hours' => 0,
                                    'status' => 'on_leave',
                                    'remarks' => 'Approved Leave: ' . ($leave->type_label ?? ucfirst(str_replace('_', ' ', $leave->type))),
                                ]
                            );
                            $entry->leave_type_label = $leave->type_label ?? ucfirst(str_replace('_', ' ', $leave->type));
                            $entry->setRelation('user', $leave->user);
                            $leaveEntries->push($entry);
                        } else {
                            $existingDtr->remarks = DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                                (string) ($existingDtr->remarks ?? ''),
                                $leave
                            );
                            $existingDtr->save();
                        }
                    } elseif ($leave->type === 'absent') {
                        // Absent leave: should not add 8 hours, keep 0 hours and mark as absent.
                        if (!$existingDtr) {
                            $entry = Dtr::firstOrCreate(
                                [
                                    'user_id' => $leave->user_id,
                                    'date' => $day->copy(),
                                ],
                                [
                                    'total_hours' => 0,
                                    'overtime_hours' => 0,
                                    'status' => 'absent',
                                    'remarks' => 'Approved Leave: Absent',
                                ]
                            );
                            $entry->leave_type_label = 'Absent';
                            $entry->setRelation('user', $leave->user);
                            $leaveEntries->push($entry);
                        } else {
                            // Normalize older records that may have been created as 8h on leave.
                            $existingDtr->total_hours = 0;
                            $existingDtr->overtime_hours = 0;
                            $existingDtr->status = 'absent';
                            if (empty($existingDtr->remarks) || strpos((string) $existingDtr->remarks, 'Absent') === false) {
                                $existingDtr->remarks = 'Approved Leave: Absent';
                            }
                            $existingDtr->save();
                        }
                    } elseif ($leave->type === 'offset') {
                        // Offset: parse total hours from reason field and divide by days
                        $raw = $leave->reason ?? '';
                        $totalOffsetHours = 8.0; // Default: 1 day = 8 hours

                        if (preg_match('/Hours to Deduct:\s*([0-9]{2}):([0-9]{2})/', $raw, $m)) {
                            $totalOffsetHours = (int)$m[1] + ((int)$m[2] / 60); // Convert to decimal hours
                        }

                        // Calculate hours per day (distribute total offset hours across all days)
                        $days = $start->diffInDays($end) + 1;
                        $offsetHoursPerDay = $days > 0 ? $totalOffsetHours / $days : $totalOffsetHours;

                        if ($existingDtr) {
                            $existingDtr->remarks = DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                                (string) ($existingDtr->remarks ?? ''),
                                $leave
                            );
                            $existingDtr->save();
                        } else {
                            // Fallback when approval sync did not create a row yet
                            $entry = Dtr::firstOrCreate(
                                [
                                    'user_id' => $leave->user_id,
                                    'date' => $day->copy(),
                                ],
                                [
                                    'offset_hours' => $offsetHoursPerDay,
                                    'total_hours' => $offsetHoursPerDay,
                                    'overtime_hours' => DtrRecordHours::overtimeFromTotal($offsetHoursPerDay),
                                    'status' => 'on_leave',
                                    'remarks' => DtrApprovedLeaveRemark::offsetCategoryRemark()
                                        .' | '
                                        .DtrApprovedLeaveRemark::storedRemark('offset'),
                                ]
                            );
                            $entry->leave_type_label = $leave->type_label ?? 'Offset';
                            $entry->setRelation('user', $leave->user);
                            $leaveEntries->push($entry);
                        }
                    } elseif ($leave->type === 'travel') {
                        // Travel leave: DTR records are already created when approved, so just ensure they're included
                        // If DTR doesn't exist (shouldn't happen, but fallback), create it
                        if (!$existingDtr) {
                            // This shouldn't happen since travel creates DTR on approval, but fallback
                            $entry = Dtr::firstOrCreate(
                                [
                                    'user_id' => $leave->user_id,
                                    'date' => $day->copy(),
                                ],
                                [
                                    'total_hours' => 8.0, // Default, but should use actual hours from DTR
                                    'overtime_hours' => 0,
                                    'status' => 'travel',
                                    'remarks' => 'Approved Travel Leave',
                                ]
                            );
                            $entry->leave_type_label = 'Travel';
                            $entry->setRelation('user', $leave->user);
                            $leaveEntries->push($entry);
                        } else {
                            // DTR exists - ensure it's marked as travel if it's a travel leave
                            if ($existingDtr->status !== 'travel') {
                                $existingDtr->status = 'travel';
                            }
                            $existingDtr->remarks = DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                                (string) ($existingDtr->remarks ?? ''),
                                $leave
                            );
                            $existingDtr->save();
                        }
                    } elseif ($leave->type === 'work_from_home') {
                        // Work From Home should not auto-create 8h DTR entries.
                        // DTR hours for WFH are expected to come from imported/actual records.
                        // Preserve imported remarks and append approved request type for visibility.
                        if ($existingDtr) {
                            $existingDtr->remarks = DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                                (string) ($existingDtr->remarks ?? ''),
                                $leave
                            );
                            $existingDtr->save();
                        }
                        continue;
                    } else {
                        // Other leave types: create entry with 08:00 hours
                        if (!$existingDtr) {
                            $entry = Dtr::firstOrCreate(
                                [
                                    'user_id' => $leave->user_id,
                                    'date' => $day->copy(),
                                ],
                                [
                                    'total_hours' => 8.0,
                                    'overtime_hours' => 0, // Will be calculated from total_hours
                                    'status' => 'on_leave',
                                    'remarks' => 'Approved Leave: ' . ($leave->type_label ?? ucfirst(str_replace('_', ' ', $leave->type))),
                                ]
                            );
                            $entry->leave_type_label = $leave->type_label ?? ucfirst(str_replace('_', ' ', $leave->type));
                            $entry->setRelation('user', $leave->user);
                            $leaveEntries->push($entry);
                        } else {
                            $existingDtr->remarks = DtrApprovedLeaveRemark::mergeRemarksWithLatestLeaveRequest(
                                (string) ($existingDtr->remarks ?? ''),
                                $leave
                            );
                            $existingDtr->save();
                        }
                    }
                }
            }

            if ($leaveEntries->isNotEmpty()) {
                $dtrs = $dtrs->merge($leaveEntries)->sortBy([
                    ['date', 'desc'],
                    ['user_id', 'asc'],
                ])->values();
            }
        }

        // Fill missing weekday entries per employee so each week clearly shows:
        // - ABSENT if employee has no DTR on a date where at least one employee has DTR data
        // - HOLIDAY if the date is marked on System → Calendar (auto 8:00)
        if ($dateFrom && $dateTo && !empty($employees) && count($employees) > 0) {
            // Use all employees in current scope (filters/department restrictions),
            // not only employees who already have DTR rows.
            $employeeMap = [];
            foreach ($employees as $employee) {
                $employeeMap[$employee->id] = $employee;
            }

            $existingMap = [];
            foreach ($dtrs as $dtr) {
                $dateKey = $dtr->date->format('Y-m-d');
                $existingMap[$dtr->user_id][$dateKey] = true;
            }

            $holidayMap = DtrHolidayCalendar::mapForRange($dateFrom->copy()->startOfDay(), $dateTo->copy()->startOfDay());
            DtrHolidayCalendar::applyRegularHolidayCreditsToCollection($dtrs, $holidayMap);

            $syntheticEntries = collect();
            $period = CarbonPeriod::create($dateFrom->copy()->startOfDay(), $dateTo->copy()->startOfDay());

            foreach ($period as $day) {
                // Weekdays only for work-week DTR auto-labeling
                if ($day->isWeekend()) {
                    continue;
                }

                $dateKey = $day->format('Y-m-d');

                foreach ($employeeMap as $employeeId => $employeeModel) {
                    if (isset($existingMap[$employeeId][$dateKey])) {
                        continue;
                    }

                    $entry = new Dtr([
                        'user_id' => $employeeId,
                        'date' => $day->copy(),
                    ] + DtrHolidayCalendar::missingDayAttributes($day, $holidayMap[$dateKey] ?? null, (int) $employeeId));
                    $entry->is_synthetic = true;
                    $entry->setRelation('user', $employeeModel);
                    $syntheticEntries->push($entry);
                }
            }

            if ($syntheticEntries->isNotEmpty()) {
                $dtrs = $dtrs->merge($syntheticEntries)->sortBy([
                    ['date', 'desc'],
                    ['user_id', 'asc'],
                ])->values();
            }
        }

        // Group DTRs by Month -> ISO Week -> Employee
        $groupedDtrs = [];
        $employeesById = [];
        foreach ($employees as $employeeModel) {
            $employeesById[$employeeModel->id] = $employeeModel;
        }

        foreach ($dtrs as $dtr) {
            $monthKey = $dtr->date->format('Y-m');
            $monthLabel = $dtr->date->format('F Y');

            $isoYear = $dtr->date->format('o');
            $weekNumber = $dtr->date->isoWeek;
            $weekKey = $isoYear . '-W' . $weekNumber;

            $weekStart = $dtr->date->copy()->startOfWeek();
            $weekEnd = $dtr->date->copy()->endOfWeek();
            $weekLabel = 'Week ' . $weekNumber . ' (' . $weekStart->format('M d') . ' - ' . $weekEnd->format('M d') . ')';

            $employeeId = $dtr->user_id;

            if (!isset($groupedDtrs[$monthKey])) {
                $groupedDtrs[$monthKey] = [
                    'label' => $monthLabel,
                    'weeks' => [],
                ];
            }

            if (!isset($groupedDtrs[$monthKey]['weeks'][$weekKey])) {
                $seedEmployees = [];
                foreach ($employeesById as $seedEmployeeId => $seedEmployeeModel) {
                    $seedEmployees[$seedEmployeeId] = [
                        'employee' => $seedEmployeeModel,
                        'records' => [],
                    ];
                }
                $groupedDtrs[$monthKey]['weeks'][$weekKey] = [
                    'label' => $weekLabel,
                    'week_start' => $weekStart->toDateString(),
                    'week_end' => $weekEnd->toDateString(),
                    'employees' => $seedEmployees,
                ];
            }

            if (!isset($groupedDtrs[$monthKey]['weeks'][$weekKey]['employees'][$employeeId])) {
                $groupedDtrs[$monthKey]['weeks'][$weekKey]['employees'][$employeeId] = [
                    'employee' => $dtr->user,
                    'records' => [],
                ];
            }

            $groupedDtrs[$monthKey]['weeks'][$weekKey]['employees'][$employeeId]['records'][] = $dtr;
        }

        // Ensure each employee shows complete weekdays for every displayed week.
        // Missing days are labeled HOLIDAY (admin calendar) or ABSENT.
        foreach ($groupedDtrs as &$monthGroup) {
            foreach ($monthGroup['weeks'] as &$weekGroup) {
                $weekStart = Carbon::parse($weekGroup['week_start'])->startOfDay();
                $weekEnd = Carbon::parse($weekGroup['week_end'])->startOfDay();
                $period = CarbonPeriod::create($weekStart, $weekEnd);
                $holidayMap = DtrHolidayCalendar::mapForRange($weekStart, $weekEnd);

                foreach ($weekGroup['employees'] as &$empGroup) {
                    $recordMap = [];
                    foreach (($empGroup['records'] ?? []) as $rec) {
                        $recordMap[$rec->date->format('Y-m-d')] = $rec;
                    }

                    foreach ($period as $day) {
                        if ($day->isWeekend()) {
                            continue;
                        }

                        $dateKey = $day->format('Y-m-d');
                        if (isset($recordMap[$dateKey])) {
                            DtrHolidayCalendar::applyRegularHolidayToRecordIfEligible(
                                $recordMap[$dateKey],
                                $holidayMap[$dateKey] ?? null
                            );
                            continue;
                        }

                        $synthetic = new Dtr([
                            'user_id' => $empGroup['employee']->id,
                            'date' => $day->copy(),
                        ] + DtrHolidayCalendar::missingDayAttributes($day, $holidayMap[$dateKey] ?? null, (int) $empGroup['employee']->id));
                        $synthetic->is_synthetic = true;
                        $synthetic->setRelation('user', $empGroup['employee']);
                        $empGroup['records'][] = $synthetic;
                    }

                    usort($empGroup['records'], function ($a, $b) {
                        return strcmp($a->date->format('Y-m-d'), $b->date->format('Y-m-d'));
                    });
                }
                unset($empGroup);
            }
            unset($weekGroup);
        }
        unset($monthGroup);

        $totalRecords = 0;
        $shownFrom = null;
        $shownTo = null;
        foreach ($groupedDtrs as $monthGroup) {
            foreach (($monthGroup['weeks'] ?? []) as $weekGroup) {
                $weekStartDate = Carbon::parse($weekGroup['week_start'])->startOfDay();
                $weekEndDate = Carbon::parse($weekGroup['week_end'])->startOfDay();
                $shownFrom = $shownFrom === null || $weekStartDate->lt($shownFrom) ? $weekStartDate : $shownFrom;
                $shownTo = $shownTo === null || $weekEndDate->gt($shownTo) ? $weekEndDate : $shownTo;
                foreach (($weekGroup['employees'] ?? []) as $employeeGroup) {
                    $totalRecords += count($employeeGroup['records'] ?? []);
                }
            }
        }

        // Regular holidays in view (with exclusions) for the per-employee "Exclude from holiday" action.
        $dtrHolidayMap = $shownFrom && $shownTo
            ? array_filter(
                DtrHolidayCalendar::mapForRange($shownFrom, $shownTo),
                fn (DtrHoliday $holiday) => $holiday->type === DtrHoliday::TYPE_REGULAR
            )
            : [];

        $previousBrowseMonth = null;
        $nextBrowseMonth = null;
        if ($lazyMonthBrowsing && $browseMonth && $employees->isNotEmpty()) {
            $employeeIds = $employees->pluck('id');

            $earliestDtrDate = Dtr::whereIn('user_id', $employeeIds)->min('date');
            $earliestLeaveDate = LeaveRequest::whereIn('user_id', $employeeIds)
                ->where('status', 'approved')
                ->where('type', '!=', 'overtime')
                ->coveringCalendarDays()
                ->min('start_date');

            $earliestMonth = null;
            if ($earliestDtrDate) {
                $earliestMonth = Carbon::parse($earliestDtrDate)->startOfMonth();
            }
            if ($earliestLeaveDate) {
                $earliestLeaveMonth = Carbon::parse($earliestLeaveDate)->startOfMonth();
                $earliestMonth = $earliestMonth
                    ? ($earliestLeaveMonth->lt($earliestMonth) ? $earliestLeaveMonth : $earliestMonth)
                    : $earliestLeaveMonth;
            }

            if ($earliestMonth && $browseMonth->gt($earliestMonth)) {
                $previousBrowseMonth = $browseMonth->copy()->subMonth()->format('Y-m');
            }

            $currentMonth = Carbon::today()->startOfMonth();
            if ($browseMonth->lt($currentMonth)) {
                $nextBrowseMonth = $browseMonth->copy()->addMonth()->format('Y-m');
            }
        }

        return view('admin.dtr.index', compact(
            'groupedDtrs',
            'employees',
            'departments',
            'totalRecords',
            'lazyMonthBrowsing',
            'browseMonth',
            'previousBrowseMonth',
            'nextBrowseMonth',
            'dtrHolidayMap'
        ));
    }

    /**
     * Show the form for creating a new DTR record.
     */
    public function create()
    {
        $user = auth()->user();

        $employeesQuery = User::employeeDtrSubjects()
            ->where('is_active', true);

        // Apply department restrictions if user has Employee Management with restrictions
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $employeesQuery->whereIn('department_id', $allowedDepartmentIds);
            }
        }

        $employees = $employeesQuery->orderBy('name')->get();

        // Determine if sections should be collapsed by default (only for students)
        $collapseByDefault = auth()->check() && auth()->user()->role === 'student';

        return view('admin.dtr.create', compact('employees', 'collapseByDefault'));
    }

    /**
     * Store a newly created DTR record.
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'required|exists:users,id',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'added_time_from_note' => 'nullable|date_format:H:i',
            'total_hours' => 'required|date_format:H:i',
            // Overtime is auto-computed as (Total Hours - 8:00) when Total Hours > 8:00
            'overtime_hours' => 'nullable|date_format:H:i',
            'status' => 'required|in:present,absent,late,half_day,on_leave,travel,holiday',
            'is_travel' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:1000',
        ]);

        // Handle travel checkbox - override status if is_travel is checked
        $status = $request->status;
        if ($request->boolean('is_travel')) {
            $status = 'travel';
        }

        // Convert HH:MM inputs to decimal hours (same for all employees and dates)
        $workedDecimal = 0;
        $addedDecimal = 0;
        $overtimeDecimal = 0;

        if ($request->filled('total_hours')) {
            [$h, $m] = explode(':', $request->total_hours);
            $workedDecimal = ((int) $h) + ((int) $m / 60);
        }

        $addedDecimal = DtrAddedTimeFromRemarks::resolveAddedHours(
            $request->remarks,
            $request->input('added_time_from_note')
        );

        // Total hours for the day = Worked + Added (offset 0 on new rows)
        $totalDecimal = $workedDecimal + $addedDecimal;

        // Overtime: use admin-entered value when provided, otherwise auto-calculate
        $overtimeDecimal = $this->resolveOvertimeDecimal($request, $totalDecimal);

        // Generate date range (excluding weekends)
        $dateFrom = Carbon::parse($request->date_from);
        $dateTo = Carbon::parse($request->date_to);
        $dateRange = [];
        $currentDate = $dateFrom->copy();
        
        while ($currentDate->lte($dateTo)) {
            // Skip weekends (Saturday = 6, Sunday = 0)
            if (!$currentDate->isWeekend()) {
                $dateRange[] = $currentDate->copy();
            }
            $currentDate->addDay();
        }

        if (empty($dateRange)) {
            return redirect()->back()
                ->withErrors(['date_from' => 'The selected date range contains only weekends. Please select a range that includes weekdays.'])
                ->withInput();
        }

        // Process bulk creation for selected employees and date range
        $userIds = $request->user_ids;
        $created = 0;
        $skipped = [];
        $errors = [];
        $today = Carbon::today();

        foreach ($userIds as $userId) {
            // Verify user is an employee
            $employee = User::where('id', $userId)
                ->whereIn('role', UserRoles::EMPLOYEE_DTR)
                ->first();

            if (!$employee) {
                $errors[] = "User ID {$userId} is not an employee.";
                continue;
            }

            foreach ($dateRange as $date) {
                // Prevent setting 'absent' status for future dates
                $dateStatus = $status;
                if ($date->gt($today) && $status === 'absent') {
                    $dateStatus = 'present'; // Change absent to present for future dates
                }

                // Check if record already exists for this date
                $existingDtr = Dtr::where('user_id', $userId)
                    ->whereDate('date', $date->toDateString())
                    ->first();

                try {
                    if ($existingDtr) {
                        DtrRecordHours::applyWorkedAndAdded($existingDtr, $workedDecimal, 0);

                        $existingRemarks = $existingDtr->remarks ?? '';
                        $newRemarks = $existingRemarks;
                        if (! empty($request->remarks)) {
                            if (! empty($existingRemarks)) {
                                $newRemarks = $existingRemarks.'; '.$request->remarks;
                            } else {
                                $newRemarks = $request->remarks;
                            }
                        }

                        $existingDtr->remarks = $newRemarks;
                        DtrAddedTimeFromRemarks::syncStoredAddedTimeFromRemarks(
                            $existingDtr,
                            $request->input('added_time_from_note')
                        );

                        $newTotal = (float) $existingDtr->total_hours;
                        $newOvertime = max($newTotal - 8.0, 0);

                        $finalStatus = $existingDtr->status === 'travel' ? 'travel' : $dateStatus;

                        $existingDtr->update([
                            'added_time_from_note' => $existingDtr->added_time_from_note,
                            'offset_hours' => $existingDtr->offset_hours ?? 0,
                            'total_hours' => $existingDtr->total_hours,
                            'overtime_hours' => $newOvertime,
                            'status' => $finalStatus,
                            'remarks' => $newRemarks,
                        ]);

                        // Calculate and store weekly deficit for this employee
                        $this->calculateAndStoreWeeklyDeficit($userId, $date);

                        $created++;
                    } else {
                        // Create new DTR record
                        Dtr::create([
                            'user_id' => $userId,
                            'date' => $date->toDateString(),
                            'added_time_from_note' => $addedDecimal,
                            'total_hours' => $totalDecimal,
                            'overtime_hours' => $overtimeDecimal,
                            'status' => $dateStatus,
                            'remarks' => $request->remarks,
                        ]);

                        // Calculate and store weekly deficit for this employee
                        $this->calculateAndStoreWeeklyDeficit($userId, $date);

                        $created++;
                    }
                } catch (\Exception $e) {
                    Log::error("DTR creation/update failed for user {$userId} on {$date->format('Y-m-d')}: " . $e->getMessage());
                    $errors[] = "Failed to create/update DTR for {$employee->name} on {$date->format('Y-m-d')}: " . $e->getMessage();
                }
            }
        }

        // Build success/error messages
        $messages = [];
        if ($created > 0) {
            $messages[] = "Successfully processed {$created} DTR record(s) for " . count($dateRange) . " date(s).";
        }
        if (count($errors) > 0) {
            $messages[] = "Errors: " . implode(' ', array_slice($errors, 0, 3)) . (count($errors) > 3 ? '...' : '');
        }

        if ($created > 0) {
            return redirect('/admin/dtr')
                ->with('success', implode(' ', $messages));
        } else {
            return redirect()->back()
                ->withErrors(['error' => implode(' ', $messages)])
                ->withInput();
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Dtr $dtr)
    {
        $employees = User::employeeDtrSubjects()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Convert stored decimal hours back to HH:MM for form fields
        $workedDecimal = DtrAddedTimeFromRemarks::effectiveWorkedHours($dtr);
        $workedMinutes = (int) round($workedDecimal * 60);
        $workedH = intdiv($workedMinutes, 60);
        $workedM = $workedMinutes % 60;
        $workedFormatted = sprintf('%02d:%02d', $workedH, $workedM);

        $addedDecimal = DtrAddedTimeFromRemarks::effectiveAddedHours($dtr);
        $addedMinutes = (int) round($addedDecimal * 60);
        $addedH = intdiv($addedMinutes, 60);
        $addedM = $addedMinutes % 60;
        $addedFormatted = sprintf('%02d:%02d', $addedH, $addedM);

        $overtimeFormatted = $this->formatDecimalHoursToHhMm((float) ($dtr->overtime_hours ?? 0));
        [$regularHoliday, $excludedFromHoliday] = $this->regularHolidayFor($dtr->date, (int) $dtr->user_id);

        return view('admin.dtr.edit', compact('dtr', 'employees', 'workedFormatted', 'addedFormatted', 'overtimeFormatted', 'regularHoliday', 'excludedFromHoliday'))
            ->with('isNewEntry', false);
    }

    /**
     * Regular holiday on this date (with exclusions) and whether the employee is excluded from it.
     *
     * @return array{0: DtrHoliday|null, 1: bool}
     */
    private function regularHolidayFor(Carbon|string|null $date, ?int $userId): array
    {
        if (! $date) {
            return [null, false];
        }

        $holiday = DtrHolidayCalendar::findForDate($date);
        if (! $holiday || $holiday->type !== DtrHoliday::TYPE_REGULAR) {
            return [null, false];
        }

        return [$holiday, $holiday->excludesUser($userId)];
    }

    /**
     * Edit form: "Not part of this holiday" excludes the employee (ABSENT unless time is entered);
     * unchecking restores the holiday for them.
     */
    private function syncHolidayExclusionFromForm(Request $request, User $employee, Dtr $dtr): void
    {
        [$holiday] = $this->regularHolidayFor($dtr->date, (int) $employee->id);
        if (! $holiday || ! $request->has('holiday_exclusion_present')) {
            return;
        }

        if ($request->boolean('not_part_of_holiday')) {
            $exclusion = DtrHolidayExclusion::firstOrCreate(
                ['dtr_holiday_id' => $holiday->id, 'user_id' => $employee->id],
                ['excluded_by' => auth()->id()]
            );
            if ($exclusion->wasRecentlyCreated) {
                Log::info('Employee excluded from holiday (DTR edit)', [
                    'holiday_id' => $holiday->id, 'employee_id' => $employee->id, 'admin_id' => auth()->id(),
                ]);
            }

            $hasTime = (float) ($dtr->total_hours ?? 0) > 0;
            if (! $hasTime && ! in_array((string) $dtr->status, ['travel', 'on_leave'], true)) {
                $dtr->update(['status' => 'absent']);
            }

            return;
        }

        $removed = DtrHolidayExclusion::where('dtr_holiday_id', $holiday->id)
            ->where('user_id', $employee->id)
            ->delete();
        if ($removed > 0) {
            Log::info('Employee holiday exclusion removed (DTR edit)', [
                'holiday_id' => $holiday->id, 'employee_id' => $employee->id, 'admin_id' => auth()->id(),
            ]);
        }
    }

    /**
     * Edit an auto-labeled (synthetic) DTR entry for a specific employee and date.
     * Full-access admins only.
     */
    public function editEntry(Request $request)
    {
        $this->assertFullAccessDtrAdmin();

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date',
        ]);

        $employee = User::where('id', $request->user_id)
            ->whereIn('role', UserRoles::EMPLOYEE_DTR)
            ->first();

        if (! $employee) {
            abort(404, 'Employee not found.');
        }

        $date = Carbon::parse($request->date)->startOfDay();
        $dtr = Dtr::where('user_id', $employee->id)
            ->whereDate('date', $date->toDateString())
            ->first();

        $isNewEntry = $dtr === null;

        if ($isNewEntry) {
            $holidayMap = DtrHolidayCalendar::mapForRange($date, $date);

            $dtr = new Dtr([
                'user_id' => $employee->id,
                'date' => $date->copy(),
            ] + DtrHolidayCalendar::missingDayAttributes($date, $holidayMap[$date->toDateString()] ?? null, (int) $employee->id));
        } else {
            $holidayMap = DtrHolidayCalendar::mapForRange($date, $date);
            DtrHolidayCalendar::applyRegularHolidayToRecordIfEligible(
                $dtr,
                $holidayMap[$date->toDateString()] ?? null
            );
        }

        $employees = User::employeeDtrSubjects()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $workedDecimal = DtrAddedTimeFromRemarks::effectiveWorkedHours($dtr);
        $workedMinutes = (int) round($workedDecimal * 60);
        $workedH = intdiv($workedMinutes, 60);
        $workedM = $workedMinutes % 60;
        $workedFormatted = sprintf('%02d:%02d', $workedH, $workedM);

        $addedDecimal = DtrAddedTimeFromRemarks::effectiveAddedHours($dtr);
        $addedMinutes = (int) round($addedDecimal * 60);
        $addedH = intdiv($addedMinutes, 60);
        $addedM = $addedMinutes % 60;
        $addedFormatted = sprintf('%02d:%02d', $addedH, $addedM);
        $overtimeFormatted = $this->formatDecimalHoursToHhMm((float) ($dtr->overtime_hours ?? 0));
        [$regularHoliday, $excludedFromHoliday] = $this->regularHolidayFor($date, (int) $employee->id);

        return view('admin.dtr.edit', compact(
            'dtr',
            'employees',
            'workedFormatted',
            'addedFormatted',
            'overtimeFormatted',
            'isNewEntry',
            'regularHoliday',
            'excludedFromHoliday'
        ));
    }

    /**
     * Persist an auto-labeled DTR entry (create or fully replace existing values).
     * Full-access admins only.
     */
    public function storeEntry(Request $request)
    {
        $this->assertFullAccessDtrAdmin();

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date',
            'added_time_from_note' => 'nullable|date_format:H:i',
            'total_hours' => 'required|date_format:H:i',
            'overtime_hours' => 'nullable|date_format:H:i',
            'status' => 'required|in:present,absent,late,half_day,on_leave,travel,holiday',
            'is_travel' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $requestDate = Carbon::parse($request->date);
        $today = Carbon::today();
        if ($requestDate->gt($today) && $request->status === 'absent') {
            return redirect()->back()
                ->withErrors(['status' => 'Cannot set absent status for future dates.'])
                ->withInput();
        }

        $status = $request->status;
        if ($request->boolean('is_travel')) {
            $status = 'travel';
        }

        $employee = User::where('id', $request->user_id)
            ->whereIn('role', UserRoles::EMPLOYEE_DTR)
            ->first();

        if (! $employee) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected user is not an employee.'])
                ->withInput();
        }

        try {
            $workedDecimal = 0;
            $addedDecimal = 0;

            if ($request->filled('total_hours')) {
                [$h, $m] = explode(':', $request->total_hours);
                $workedDecimal = ((int) $h) + ((int) $m / 60);
            }

            $addedDecimal = DtrAddedTimeFromRemarks::resolveAddedHours(
                $request->remarks,
                $request->input('added_time_from_note')
            );

            $existing = Dtr::where('user_id', $request->user_id)
                ->whereDate('date', $request->date)
                ->first();

            $wasCreated = false;
            if ($existing) {
                DtrRecordHours::setWorkedAndAdded($existing, $workedDecimal, $addedDecimal);
                $overtimeDecimal = $this->resolveOvertimeDecimal($request, (float) $existing->total_hours);
                $existing->update([
                    'added_time_from_note' => $existing->added_time_from_note,
                    'total_hours' => $existing->total_hours,
                    'overtime_hours' => $overtimeDecimal,
                    'status' => $status,
                    'remarks' => $request->remarks,
                ]);
                $dtr = $existing;
            } else {
                $wasCreated = true;
                $totalDecimal = $workedDecimal + $addedDecimal;
                $overtimeDecimal = $this->resolveOvertimeDecimal($request, $totalDecimal);
                $dtr = Dtr::create([
                    'user_id' => $request->user_id,
                    'date' => $request->date,
                    'added_time_from_note' => $addedDecimal,
                    'total_hours' => $totalDecimal,
                    'overtime_hours' => $overtimeDecimal,
                    'status' => $status,
                    'remarks' => $request->remarks,
                ]);
            }

            $this->syncHolidayExclusionFromForm($request, $employee, $dtr);
            $this->calculateAndStoreWeeklyDeficit($request->user_id, Carbon::parse($request->date));

            return redirect('/admin/dtr')
                ->with('success', $wasCreated
                    ? 'DTR record created successfully.'
                    : 'DTR record updated successfully.');
        } catch (\Exception $e) {
            Log::error('DTR entry save failed: '.$e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to save DTR record: '.$e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Restrict auto-labeled DTR editing to full-access admins.
     */
    private function assertFullAccessDtrAdmin(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Only full-access admins can edit auto-labeled DTR entries.');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Dtr $dtr)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date',
            'added_time_from_note' => 'nullable|date_format:H:i',
            'total_hours' => 'required|date_format:H:i',
            'overtime_hours' => 'nullable|date_format:H:i',
            'status' => 'required|in:present,absent,late,half_day,on_leave,travel,holiday',
            'is_travel' => 'nullable|boolean',
            'remarks' => 'nullable|string|max:1000',
        ]);

        // Prevent setting 'absent' status for future dates
        $requestDate = Carbon::parse($request->date);
        $today = Carbon::today();
        if ($requestDate->gt($today) && $request->status === 'absent') {
            return redirect()->back()
                ->withErrors(['status' => 'Cannot set absent status for future dates.'])
                ->withInput();
        }

        // Handle travel checkbox - override status if is_travel is checked
        $status = $request->status;
        if ($request->boolean('is_travel')) {
            $status = 'travel';
        }

        // Verify user is an employee
        $employee = User::where('id', $request->user_id)
            ->whereIn('role', UserRoles::EMPLOYEE_DTR)
            ->first();

        if (!$employee) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected user is not an employee.'])
                ->withInput();
        }

        try {
            // Convert HH:MM inputs to decimal hours
            $workedDecimal = 0;
            $addedDecimal = 0;

            if ($request->filled('total_hours')) {
                [$h, $m] = explode(':', $request->total_hours);
                $workedDecimal = ((int) $h) + ((int) $m / 60);
            }

            $addedDecimal = DtrAddedTimeFromRemarks::resolveAddedHours(
                $request->remarks,
                $request->input('added_time_from_note')
            );

            DtrRecordHours::setWorkedAndAdded($dtr, $workedDecimal, $addedDecimal);
            $overtimeDecimal = $this->resolveOvertimeDecimal($request, (float) $dtr->total_hours);

            $dtr->update([
                'user_id' => $request->user_id,
                'date' => $request->date,
                'added_time_from_note' => $dtr->added_time_from_note,
                'total_hours' => $dtr->total_hours,
                'overtime_hours' => $overtimeDecimal,
                'status' => $status,
                'remarks' => $request->remarks,
            ]);

            $this->syncHolidayExclusionFromForm($request, $employee, $dtr);

            // Calculate and store weekly deficit
            $this->calculateAndStoreWeeklyDeficit($request->user_id, Carbon::parse($request->date));

            return redirect('/admin/dtr')
                ->with('success', 'DTR record updated successfully.');
        } catch (\Exception $e) {
            Log::error('DTR update failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to update DTR record: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    /**
     * Remove credited "added time from note" (often parsed from remarks) and recalculate totals.
     */
    /**
     * Exclude an employee from a regular holiday: that day becomes ABSENT unless they have Hubstaff time.
     */
    public function excludeFromHoliday(Request $request)
    {
        [$employee, $holiday] = $this->resolveHolidayExclusionTarget($request);

        DtrHolidayExclusion::firstOrCreate(
            ['dtr_holiday_id' => $holiday->id, 'user_id' => $employee->id],
            ['excluded_by' => auth()->id()]
        );

        Log::info('Employee excluded from holiday', [
            'holiday_id' => $holiday->id,
            'date' => $holiday->date->toDateString(),
            'employee_id' => $employee->id,
            'admin_id' => auth()->id(),
        ]);

        return redirect()->back()->with('success', "{$employee->name} is excluded from {$holiday->name} on ".$holiday->date->format('M d, Y').'. The day is ABSENT unless they have Hubstaff time.');
    }

    public function restoreHoliday(Request $request)
    {
        [$employee, $holiday] = $this->resolveHolidayExclusionTarget($request);

        $deleted = DtrHolidayExclusion::where('dtr_holiday_id', $holiday->id)
            ->where('user_id', $employee->id)
            ->delete();

        if ($deleted > 0) {
            Log::info('Employee holiday exclusion removed', [
                'holiday_id' => $holiday->id,
                'date' => $holiday->date->toDateString(),
                'employee_id' => $employee->id,
                'admin_id' => auth()->id(),
            ]);
        }

        return redirect()->back()->with('success', "{$holiday->name} on ".$holiday->date->format('M d, Y')." is restored for {$employee->name}.");
    }

    /**
     * @return array{0: User, 1: DtrHoliday}
     */
    private function resolveHolidayExclusionTarget(Request $request): array
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date'],
        ]);

        $employee = User::find($validated['user_id']);
        $this->assertCanManageEmployeeDtr($employee);

        $holiday = DtrHoliday::whereDate('date', Carbon::parse($validated['date'])->toDateString())
            ->where('type', DtrHoliday::TYPE_REGULAR)
            ->first();
        if (! $holiday) {
            abort(422, 'There is no regular holiday on this date.');
        }

        return [$employee, $holiday];
    }

    public function rejectRemarks(Request $request, Dtr $dtr)
    {
        $this->assertCanManageEmployeeDtrRecord($dtr);

        $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $added = (float) ($dtr->added_time_from_note ?? 0);
        if ($added <= 0) {
            return redirect()->back()
                ->withErrors(['error' => 'There is no added time from note to reject on this record.']);
        }

        try {
            $worked = DtrRecordHours::workedDecimal($dtr);
            DtrRecordHours::setWorkedAndAdded($dtr, $worked, 0.0);

            $adminNote = trim((string) ($request->input('note') ?? ''));
            $stamp = 'Added time from note rejected';
            if ($adminNote !== '') {
                $stamp .= ': '.$adminNote;
            }
            $existingRemarks = trim((string) ($dtr->remarks ?? ''));
            $dtr->remarks = $existingRemarks !== ''
                ? $existingRemarks.' | '.$stamp
                : $stamp;

            $dtr->save();

            $this->calculateAndStoreWeeklyDeficit($dtr->user_id, Carbon::parse($dtr->date));

            return redirect()->back()
                ->with('success', 'Remark-based added time was rejected. Worked hours, offset, and total were recalculated.');
        } catch (\Exception $e) {
            Log::error('DTR reject remarks failed: '.$e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to reject added time: '.$e->getMessage()]);
        }
    }

    public function destroy(Dtr $dtr)
    {
        $this->assertCanManageEmployeeDtrRecord($dtr);

        try {
            $userId = $dtr->user_id;
            $date = $dtr->date;

            $dtr->delete();

            // Recalculate weekly deficit after deletion
            $this->calculateAndStoreWeeklyDeficit($userId, Carbon::parse($date));

            return redirect('/admin/dtr')
                ->with('success', 'DTR record deleted successfully.');
        } catch (\Exception $e) {
            Log::error('DTR deletion failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to delete DTR record: ' . $e->getMessage()]);
        }
    }

    /**
     * Recalculate all deficit records for all employees
     */
    public function recalculateDeficits()
    {
        try {
            $employees = User::employeeDtrSubjects()
                ->where('is_active', true)
                ->get();

            // Use the later of "today" and the user's last DTR date as the effective current date
            $today = Carbon::today();
            $recalculatedCount = 0;
            $fixedCount = 0;

            foreach ($employees as $employee) {
                // Determine the week range based on DTR data
                $firstDtr = Dtr::where('user_id', $employee->id)->orderBy('date', 'asc')->first();
                $lastDtr = Dtr::where('user_id', $employee->id)->orderBy('date', 'desc')->first();

                if (!$firstDtr || !$lastDtr) {
                    continue;
                }

                // Effective "today" for completed-week checks
                $effectiveToday = $lastDtr->date->gt($today) ? $lastDtr->date->copy() : $today->copy();

                $weekStart = $firstDtr->date->copy()->startOfWeek();
                $lastCompletedWeekEnd = $effectiveToday->copy()->startOfWeek()->subDay(); // end of last completed week

                // Iterate each week from first DTR week to last completed week
                while ($weekStart->lte($lastCompletedWeekEnd)) {
                    $weekEnd = $weekStart->copy()->endOfWeek();

                    // Get DTR records for this week (excluding future dates)
                    $weeklyDtrs = Dtr::where('user_id', $employee->id)
                        ->whereDate('date', '>=', $weekStart->toDateString())
                        ->whereDate('date', '<=', $weekEnd->toDateString())
                        ->whereDate('date', '<=', $effectiveToday->toDateString())
                        ->get();

                    $weeklyTotalHours = 0.0;
                    foreach ($weeklyDtrs as $weeklyDtr) {
                        $day = Carbon::parse($weeklyDtr->date);
                        if ($day->isWeekend()) {
                            continue;
                        }
                        $weeklyTotalHours += \App\Support\DtrEmployeeAttendance::effectiveDailyTotal($weeklyDtr);
                    }
                    $weeklyBaseHours = 40.0;
                    $correctDeficitHours = max(0, $weeklyBaseHours - $weeklyTotalHours);

                    // Upsert or delete deficit record
                    if ($correctDeficitHours > 0) {
                        DtrDeficit::updateOrCreate(
                            [
                                'user_id' => $employee->id,
                                'week_start_date' => $weekStart->toDateString(),
                                'week_end_date' => $weekEnd->toDateString(),
                            ],
                            [
                                'deficit_hours' => $correctDeficitHours,
                                'is_applied' => true,
                            ]
                        );
                        $fixedCount++;
                    } else {
                        // No deficit -> remove any existing record
                        DtrDeficit::where('user_id', $employee->id)
                            ->where('week_start_date', $weekStart->toDateString())
                            ->where('week_end_date', $weekEnd->toDateString())
                            ->delete();
                    }

                    $recalculatedCount++;

                    // Move to next week
                    $weekStart->addWeek();
                }

                // Remove any deficit records outside the valid range (before first DTR or after last completed week)
                DtrDeficit::where('user_id', $employee->id)
                    ->where(function ($q) use ($firstDtr, $lastCompletedWeekEnd) {
                        $q->whereDate('week_start_date', '<', $firstDtr->date->copy()->startOfWeek()->toDateString())
                          ->orWhereDate('week_end_date', '>', $lastCompletedWeekEnd->toDateString());
                    })
                    ->delete();
            }

            return redirect('/admin/dtr')
                ->with('success', "Recalculated {$recalculatedCount} deficit records. Fixed {$fixedCount} incorrect records.");
        } catch (\Exception $e) {
            Log::error('Deficit recalculation failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to recalculate deficits: ' . $e->getMessage()]);
        }
    }

    /**
     * Import DTR records from CSV file
     */
    public function import(Request $request)
    {
        $request->validate([
            // Validate by extension — CSV MIME types vary widely by browser/OS and often fail mimes:csv
            'csv_file' => ['required', 'file', 'max:5120', 'extensions:csv,txt'],
        ]);

        try {
            $importType = $request->input('type') === 'student' ? 'student' : 'employee';
            $importRoleLabel = $importType === 'student' ? 'Student' : 'Employee';

            $file = $request->file('csv_file');
            $handle = fopen($file->getRealPath(), 'r');

            // Skip header row
            $header = fgetcsv($handle);

            $imported = 0;
            $skipped = 0;
            $errors = [];
            $affectedUserIds = [];

            DB::beginTransaction();

            while (($row = fgetcsv($handle)) !== false) {
                // Require at least 4 columns: Email, Date, Worked Hours, Added Time From Note.
                // Supports both formats:
                // - New: Email, Date, Worked Hours, Added Time, Activity Percentage, Remarks
                // - Legacy: Email, Date, Worked Hours, Added Time, Remarks
                if (count($row) < 4) {
                    $skipped++;
                    continue;
                }

                try {
                    // Expected CSV format (same calculation logic as manual creation):
                    // [Student|Employee] Email, Date (YYYY-MM-DD), Worked Hours (HH:MM),
                    // Added Time From Note (HH:MM), Activity Percentage (0-100), Remarks
                    // Total Hours, Overtime Hours, and Status are automatically calculated/determined by the system
                    $email = trim((string) ($row[0] ?? ''));
                    // Strip UTF-8 BOM that Excel sometimes leaves on the first cell
                    $email = preg_replace('/^\xEF\xBB\xBF/', '', $email) ?? $email;
                    $email = trim($email);
                    $date = trim($row[1] ?? '');
                    $workedHours = trim($row[2] ?? '00:00');
                    $addedTimeFromNote = trim($row[3] ?? '00:00');
                    $activityPercentageRaw = '';
                    $remarks = '';
                    if (count($row) >= 6) {
                        $activityPercentageRaw = trim($row[4] ?? '');
                        $remarks = trim($row[5] ?? '');
                    } else {
                        $remarks = trim($row[4] ?? '');
                    }

                    // Validate required fields
                    if (empty($email) || empty($date)) {
                        $skipped++;
                        continue;
                    }

                    // Find user by email (case-insensitive). Employee DTR also covers admin/hr who work hours.
                    $userQuery = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)]);
                    if ($importType === 'student') {
                        $userQuery->where('role', 'student');
                    } else {
                        $userQuery->whereIn('role', UserRoles::EMPLOYEE_DTR);
                    }
                    $user = $userQuery->first();

                    if (!$user) {
                        $errors[] = "{$importRoleLabel} not found: {$email}";
                        $skipped++;
                        continue;
                    }

                    // Parse date
                    try {
                        $dateObj = Carbon::parse($date);
                    } catch (\Exception $e) {
                        $errors[] = "Invalid date format for {$email}: {$date}";
                        $skipped++;
                        continue;
                    }

                    // Helper to convert HH:MM to decimal hours (no AM/PM)
                    $toDecimal = function (?string $time) {
                        $time = trim((string) $time);
                        if ($time === '' || $time === '0' || $time === '00:00') {
                            return 0.0;
                        }

                        // Expect HH:MM, fallback to hours only if no colon
                        if (str_contains($time, ':')) {
                            [$h, $m] = explode(':', $time);
                            $h = (int) $h;
                            $m = (int) $m;
                        } else {
                            $h = (int) $time;
                            $m = 0;
                        }

                        return $h + ($m / 60);
                    };

                    $workedHoursValue = $toDecimal($workedHours);

                    // Parse optional activity percentage (0-100).
                    $activityPercentageValue = null;
                    if ($activityPercentageRaw !== '') {
                        $normalizedPercentage = str_replace('%', '', $activityPercentageRaw);
                        if (!is_numeric($normalizedPercentage)) {
                            $errors[] = "Invalid activity percentage for {$email} on {$date}: {$activityPercentageRaw}";
                            $skipped++;
                            continue;
                        }

                        $activityPercentageValue = round((float) $normalizedPercentage, 2);
                        if ($activityPercentageValue < 0 || $activityPercentageValue > 100) {
                            $errors[] = "Activity percentage must be between 0 and 100 for {$email} on {$date}: {$activityPercentageRaw}";
                            $skipped++;
                            continue;
                        }
                    }

                    // Build remarks - include the original Added Time From Note value for visibility
                    $remarksParts = [];

                    // Add original Added Time From Note value if provided
                    if ($addedTimeFromNote !== '' && $addedTimeFromNote !== '00:00' && $addedTimeFromNote !== '0') {
                        $remarksParts[] = $addedTimeFromNote;
                    }

                    // Add original remarks if provided
                    if ($remarks !== '') {
                        $remarksParts[] = $remarks;
                    }

                    $finalRemarks = implode(' | ', $remarksParts);

                    $addedTimeFromNoteValue = DtrAddedTimeFromRemarks::resolveAddedHours(
                        $remarks,
                        $addedTimeFromNote
                    );

                    // Total hours = Worked + Added
                    $totalHoursValue = $workedHoursValue + $addedTimeFromNoteValue;

                    // Overtime is derived as Total Hours beyond standard 8:00
                    $standardHours = 8.0;
                    $overtimeHoursValue = $totalHoursValue > $standardHours
                        ? $totalHoursValue - $standardHours
                        : 0;

                    // Automatically determine status based on total hours
                    // If total hours is 0, status is 'absent' (but not for future dates)
                    // If total hours > 0 and < 4, status is 'half_day'
                    // If total hours >= 4, status is 'present'
                    $today = Carbon::today();
                    if ($totalHoursValue == 0) {
                        // Only set absent if the date is today or in the past
                        if ($dateObj->lte($today)) {
                            $status = 'absent';
                        } else {
                            // For future dates with 0 hours, set as 'present' (not yet recorded)
                            $status = 'present';
                        }
                    } elseif ($totalHoursValue > 0 && $totalHoursValue < 4) {
                        $status = 'half_day';
                    } else {
                        $status = 'present';
                    }

                    $existingDtr = Dtr::where('user_id', $user->id)
                        ->whereDate('date', $dateObj->format('Y-m-d'))
                        ->first();

                    if ($existingDtr) {
                        // CSV is the source of truth for Hubstaff hours on that day: replace worked/added
                        // instead of adding onto whatever was already stored (leave offset_hours is kept).
                        DtrRecordHours::setWorkedAndAdded(
                            $existingDtr,
                            $workedHoursValue,
                            $addedTimeFromNoteValue
                        );

                        // Keep approved-leave remark labels; replace the rest with this import's remarks
                        // so re-imports do not stack "02:00 | …" and inflate Added Time.
                        $leaveRemarkParts = [];
                        foreach (preg_split('/\s*\|\s*/', (string) ($existingDtr->remarks ?? '')) ?: [] as $segment) {
                            $segment = trim((string) $segment);
                            if ($segment === '') {
                                continue;
                            }
                            if (DtrApprovedLeaveRemark::stripApprovedLeaveLabels($segment) === '') {
                                $leaveRemarkParts[] = $segment;
                            }
                        }
                        $existingDtr->remarks = implode(' | ', array_values(array_filter(
                            array_merge($finalRemarks !== '' ? [$finalRemarks] : [], $leaveRemarkParts)
                        )));

                        if ($activityPercentageValue !== null) {
                            $existingDtr->activity_percentage = $activityPercentageValue;
                        }

                        if ($existingDtr->status !== 'travel') {
                            $existingDtr->status = $status;
                        }

                        $existingDtr->save();
                        $this->calculateAndStoreWeeklyDeficit($user->id, $dateObj);

                        if (! in_array($user->id, $affectedUserIds)) {
                            $affectedUserIds[] = $user->id;
                        }

                        $imported++;

                        continue;
                    }

                    Dtr::create([
                        'user_id' => $user->id,
                        'date' => $dateObj->format('Y-m-d'),
                        'added_time_from_note' => $addedTimeFromNoteValue,
                        'total_hours' => $totalHoursValue,
                        'overtime_hours' => $overtimeHoursValue,
                        'activity_percentage' => $activityPercentageValue,
                        'status' => $status,
                        'remarks' => $finalRemarks,
                    ]);

                    // Calculate and store weekly deficit - same as manual creation
                    $this->calculateAndStoreWeeklyDeficit($user->id, $dateObj);

                    // Track affected user
                    if (!in_array($user->id, $affectedUserIds)) {
                        $affectedUserIds[] = $user->id;
                    }

                    $imported++;
                } catch (\Exception $e) {
                    Log::error('DTR import error: ' . $e->getMessage());
                    $errors[] = "Error processing row: " . $e->getMessage();
                    $skipped++;
                }
            }

            fclose($handle);
            DB::commit();

            // Note: Weekly deficits are already calculated per record (same as manual creation)
            // No need to recalculate all weeks since we calculate for each imported record

            $message = "Successfully imported {$imported} {$importRoleLabel} DTR record(s).";
            if ($skipped > 0) {
                $message .= " {$skipped} record(s) skipped.";
            }

            $redirectUrl = $importType === 'student' ? '/admin/student-dtr' : '/admin/dtr';

            return redirect($redirectUrl)
                ->with('success', $message)
                ->with('import_errors', $errors);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('DTR import failed: ' . $e->getMessage());

            $redirectUrl = $request->input('type') === 'student' ? '/admin/student-dtr' : '/admin/dtr';

            return redirect($redirectUrl)
                ->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Download CSV template for DTR import
     */
    public function downloadTemplate()
    {
        $templateData = [
            [
                'Employee Email',
                'Date (YYYY-MM-DD)',
                'Hubstaff Hours (HH:MM)',
                'Added Time From Note (HH:MM)',
                'Activity Percentage (0-100)',
                'Remarks',
            ],
            ['employee@example.com', '2024-12-01', '08:00', '00:00', '96', 'Regular work day'],
            ['employee@example.com', '2024-12-02', '08:00', '02:00', '88.5', 'Overtime work - Total will be 10:00, Overtime will be 02:00'],
            ['employee@example.com', '2024-12-03', '04:00', '00:00', '72', 'Half day - Status will be automatically determined'],
            ['employee@example.com', '2024-12-04', '00:00', '00:00', '0', 'Absent - Status will be automatically determined'],
            ['employee@example.com', '2024-12-05', '08:00', '00:00', '100', 'Full day work'],
        ];

        $filename = 'dtr_import_template_' . date('Y-m-d') . '.csv';

        // Create CSV content
        $handle = fopen('php://temp', 'r+');

        // Add BOM for Excel compatibility (UTF-8 BOM)
        fwrite($handle, "\xEF\xBB\xBF");

        foreach ($templateData as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Transfer-Encoding' => 'binary',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Calculate and store weekly deficit for a user
     */
    private function calculateAndStoreWeeklyDeficit($userId, Carbon $date)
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

            // Weekly total: capped at 8:00 per weekday (overtime excluded from base)
            $weeklyTotalHours = 0.0;
            foreach ($weeklyDtrs as $weeklyDtr) {
                $day = Carbon::parse($weeklyDtr->date);
                if ($day->isWeekend()) {
                    continue;
                }
                $weeklyTotalHours += \App\Support\DtrEmployeeAttendance::effectiveDailyTotal($weeklyDtr);
            }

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
            Log::error('Failed to calculate weekly deficit: ' . $e->getMessage(), [
                'user_id' => $userId,
                'date' => $date->toDateString(),
            ]);
        }
    }

    /**
     * Display a listing of all student time records.
     */
    public function studentIndex(Request $request)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to access Student Management.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        $search = trim((string) $request->input('search', ''));

        $query = Dtr::with(['user.university'])
            ->whereHas('user', function ($q) use ($allowedDepartmentIds, $request, $search) {
                $q->where('role', 'student');
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
                if ($request->filled('university_id')) {
                    $q->where('university_id', $request->university_id);
                }
                if ($search !== '') {
                    $this->applyStudentUserSearch($q, $search);
                }
            });

        // Filter by student
        $filterStudentId = RequestQueryInteger::positiveInt($request, 'student_id');
        if ($filterStudentId !== null) {
            $query->where('user_id', $filterStudentId);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        // Filter by status
        $selectedStatus = null;
        if ($request->filled('status')) {
            $selectedStatus = (string) $request->status;
            $query->where('status', $request->status);
        }

        // Get universities for filter dropdown
        $universities = University::where('is_active', true)
            ->orderBy('name')
            ->get();

        // Get students for filter dropdown (only students, optionally filtered by university)
        $studentsQuery = User::with('university')
            ->where('role', 'student')
            ->where('is_active', true);
        if ($allowedDepartmentIds !== null) {
            $studentsQuery->whereIn('department_id', $allowedDepartmentIds);
        }

        if ($request->filled('university_id')) {
            $studentsQuery->where('university_id', $request->university_id);
        }

        $allStudents = $studentsQuery->orderBy('name')->get();

        // Student dropdown: every active student who has at least one DTR record
        $studentsDropdownQuery = User::query()
            ->where('role', 'student')
            ->where('is_active', true)
            ->whereHas('dtrs');
        if ($allowedDepartmentIds !== null) {
            $studentsDropdownQuery->whereIn('department_id', $allowedDepartmentIds);
        }
        if ($request->filled('university_id')) {
            $studentsDropdownQuery->where('university_id', $request->university_id);
        }
        if ($search !== '') {
            $this->applyStudentUserSearch($studentsDropdownQuery, $search);
        }
        $students = $studentsDropdownQuery->orderBy('name')->get(['id', 'name']);

        // Main list: by default only students who still need training hours (unless searching)
        $studentsWithRemainingTime = [];
        $searchProvided = $search !== '';

        foreach ($allStudents as $student) {
            $requiredHours = (float) ($student->required_training_hours ?? 0);
            $totalDtrHours = (float) Dtr::where('user_id', $student->id)->sum('total_hours');
            $remainingHours = $requiredHours - $totalDtrHours;

            if ($remainingHours > 0 || $searchProvided) {
                $studentsWithRemainingTime[] = $student->id;
            }
        }

        $studentFilterApplied = $filterStudentId !== null;
        if (! $searchProvided && ! $studentFilterApplied) {
            if (! empty($studentsWithRemainingTime)) {
                $query->whereIn('user_id', $studentsWithRemainingTime);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $dtrs = $query->orderBy('date', 'desc')
            ->orderBy('user_id')
            ->get();

        $totalRecords = $dtrs->count();

        // Group DTRs by Month -> ISO Week -> Student
        $groupedDtrs = [];

        foreach ($dtrs as $dtr) {
            $monthKey = $dtr->date->format('Y-m');
            $monthLabel = $dtr->date->format('F Y');

            $isoYear = $dtr->date->format('o');
            $weekNumber = $dtr->date->isoWeek;
            $weekKey = $isoYear . '-W' . $weekNumber;

            $weekStart = $dtr->date->copy()->startOfWeek();
            $weekEnd = $dtr->date->copy()->endOfWeek();
            $weekLabel = 'Week ' . $weekNumber . ' (' . $weekStart->format('M d') . ' - ' . $weekEnd->format('M d') . ')';

            $studentId = $dtr->user_id;

            if (!isset($groupedDtrs[$monthKey])) {
                $groupedDtrs[$monthKey] = [
                    'label' => $monthLabel,
                    'weeks' => [],
                ];
            }

            if (!isset($groupedDtrs[$monthKey]['weeks'][$weekKey])) {
                $groupedDtrs[$monthKey]['weeks'][$weekKey] = [
                    'label' => $weekLabel,
                    'students' => [],
                ];
            }

            if (!isset($groupedDtrs[$monthKey]['weeks'][$weekKey]['students'][$studentId])) {
                $groupedDtrs[$monthKey]['weeks'][$weekKey]['students'][$studentId] = [
                    'student' => $dtr->user,
                    'records' => [],
                ];
            }

            $groupedDtrs[$monthKey]['weeks'][$weekKey]['students'][$studentId]['records'][] = $dtr;
        }

        return view('admin.dtr.student-index', compact('groupedDtrs', 'students', 'universities', 'totalRecords'));
    }

    /**
     * Show the form for creating a new student DTR record.
     */
    public function studentCreate()
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to access Student Management.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        $students = User::where('role', 'student')
            ->where('is_active', true)
            ->when($allowedDepartmentIds !== null, function ($q) use ($allowedDepartmentIds) {
                $q->whereIn('department_id', $allowedDepartmentIds);
            })
            ->orderBy('name')
            ->get();

        // Determine if sections should be collapsed by default (only for students)
        $collapseByDefault = true; // Always collapsed for student DTR creation

        return view('admin.dtr.student-create', compact('students', 'collapseByDefault'));
    }

    /**
     * Store a newly created student DTR record.
     */
    public function studentStore(Request $request)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date',
            'added_time_from_note' => 'nullable|date_format:H:i',
            'total_hours' => 'required|date_format:H:i',
            'overtime_hours' => 'nullable|date_format:H:i',
            'status' => 'required|in:present,absent,late,half_day,on_leave,travel,holiday',
            'remarks' => 'nullable|string|max:1000',
        ]);

        // Verify user is a student
        $student = User::where('id', $request->user_id)
            ->where('role', 'student')
            ->first();

        if (!$student) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected user is not a student.'])
                ->withInput();
        }
        if ($allowedDepartmentIds !== null && !in_array($student->department_id, $allowedDepartmentIds, true)) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected student is outside your assigned departments.'])
                ->withInput();
        }

        // Check if record already exists for this date
        $existingDtr = Dtr::where('user_id', $request->user_id)
            ->whereDate('date', $request->date)
            ->first();

        if ($existingDtr) {
            return redirect()->back()
                ->withErrors(['date' => 'A DTR record already exists for this student on this date.'])
                ->withInput();
        }

        try {
            // Convert HH:MM inputs to decimal hours
            $workedDecimal = 0;
            $addedDecimal = 0;
            $overtimeDecimal = 0;

            if ($request->filled('total_hours')) {
                [$h, $m] = explode(':', $request->total_hours);
                $workedDecimal = ((int) $h) + ((int) $m / 60);
            }

            if ($request->filled('added_time_from_note')) {
                [$eh, $em] = explode(':', $request->added_time_from_note);
                $addedDecimal = ((int) $eh) + ((int) $em / 60);
            }

            // Total hours for the day = Worked + Added
            $totalDecimal = $workedDecimal + $addedDecimal;

            // Overtime is any hours beyond the standard 8:00
            $standardDecimal = 8.0;
            $overtimeDecimal = $totalDecimal > $standardDecimal
                ? $totalDecimal - $standardDecimal
                : 0;

            $dtr = Dtr::create([
                'user_id' => $request->user_id,
                'date' => $request->date,
                'added_time_from_note' => $addedDecimal,
                'total_hours' => $totalDecimal,
                'overtime_hours' => $overtimeDecimal,
                'status' => $request->status,
                'remarks' => $request->remarks,
            ]);

            // Calculate and store weekly deficit
            $this->calculateAndStoreWeeklyDeficit($request->user_id, Carbon::parse($request->date));

            return redirect('/admin/student-dtr')
                ->with('success', 'Student DTR record added successfully.');
        } catch (\Exception $e) {
            Log::error('Student DTR creation failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to create student DTR record: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Show the form for editing the specified student DTR resource.
     */
    public function studentEdit(Dtr $dtr)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;
        // Verify this is a student DTR
        if (!$dtr->user || $dtr->user->role !== 'student') {
            abort(404, 'DTR record not found for students.');
        }
        if ($allowedDepartmentIds !== null && !in_array($dtr->user->department_id, $allowedDepartmentIds, true)) {
            abort(403, 'Access denied. You cannot manage this student department.');
        }

        $students = User::where('role', 'student')
            ->where('is_active', true)
            ->when($allowedDepartmentIds !== null, function ($q) use ($allowedDepartmentIds) {
                $q->whereIn('department_id', $allowedDepartmentIds);
            })
            ->orderBy('name')
            ->get();

        // Convert stored decimal hours back to HH:MM for form fields
        $workedDecimal = max(($dtr->total_hours ?? 0) - ($dtr->added_time_from_note ?? 0), 0);
        $workedMinutes = (int) round($workedDecimal * 60);
        $workedH = intdiv($workedMinutes, 60);
        $workedM = $workedMinutes % 60;
        $workedFormatted = sprintf('%02d:%02d', $workedH, $workedM);

        $addedMinutes = (int) round(($dtr->added_time_from_note ?? 0) * 60);
        $addedH = intdiv($addedMinutes, 60);
        $addedM = $addedMinutes % 60;
        $addedFormatted = sprintf('%02d:%02d', $addedH, $addedM);

        // Determine if sections should be collapsed by default
        $collapseByDefault = true;

        return view('admin.dtr.student-edit', compact('dtr', 'students', 'collapseByDefault', 'workedFormatted', 'addedFormatted'));
    }

    /**
     * Update the specified student DTR resource in storage.
     */
    public function studentUpdate(Request $request, Dtr $dtr)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;

        // Log the incoming request
        Log::info('Student DTR Update Request', [
            'dtr_id' => $dtr->id,
            'method' => $request->method(),
            'route' => $request->route()->getName(),
            'user_id' => $request->user_id,
            'date' => $request->date,
        ]);

        // Verify this is a student DTR
        if (!$dtr->user || $dtr->user->role !== 'student') {
            abort(404, 'DTR record not found for students.');
        }
        if ($allowedDepartmentIds !== null && !in_array($dtr->user->department_id, $allowedDepartmentIds, true)) {
            abort(403, 'Access denied. You cannot manage this student department.');
        }

        // Store original values for rollback if needed
        $originalData = [
            'user_id' => $dtr->user_id,
            'date' => $dtr->date->format('Y-m-d'),
            'total_hours' => $dtr->total_hours,
            'added_time_from_note' => $dtr->added_time_from_note,
            'overtime_hours' => $dtr->overtime_hours,
            'status' => $dtr->status,
            'remarks' => $dtr->remarks,
        ];

        // Verify the record exists before we start
        if (!Dtr::where('id', $dtr->id)->exists()) {
            Log::error('DTR record does not exist at start of update!', ['dtr_id' => $dtr->id]);
            abort(404, 'DTR record not found.');
        }

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date',
            'added_time_from_note' => 'nullable|date_format:H:i',
            'total_hours' => 'required|date_format:H:i',
            'status' => 'required|in:present,absent,late,half_day,on_leave,travel,holiday',
            'remarks' => 'nullable|string|max:1000',
        ]);

        // Verify user is a student
        $student = User::where('id', $request->user_id)
            ->where('role', 'student')
            ->first();

        if (!$student) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected user is not a student.'])
                ->withInput();
        }
        if ($allowedDepartmentIds !== null && !in_array($student->department_id, $allowedDepartmentIds, true)) {
            return redirect()->back()
                ->withErrors(['user_id' => 'Selected student is outside your assigned departments.'])
                ->withInput();
        }

        // Store DTR ID before transaction
        $dtrId = $dtr->id;

        // Use database transaction to ensure atomicity
        try {
            return \DB::transaction(function () use ($request, $dtr, $dtrId, $originalData) {
            try {
            // First, check if updating date or user_id would create a duplicate
            // (there's a unique constraint on user_id + date)
            if ($request->user_id != $dtr->user_id || $request->date != $dtr->date->format('Y-m-d')) {
                $existingDtr = Dtr::where('user_id', $request->user_id)
                    ->whereDate('date', $request->date)
                    ->where('id', '!=', $dtrId)
                    ->lockForUpdate() // Lock the row to prevent race conditions
                    ->first();
                
                if ($existingDtr) {
                    return redirect()->back()
                        ->withErrors(['date' => 'A DTR record already exists for this student on this date.'])
                        ->withInput();
                }
            }

            // Convert HH:MM inputs to decimal hours
            $workedDecimal = 0;
            $addedDecimal = 0;

            // total_hours field in form is actually "Worked Hours" (base hours)
            if ($request->filled('total_hours')) {
                [$h, $m] = explode(':', $request->total_hours);
                $workedDecimal = ((int) $h) + ((int) $m / 60);
            } else {
                // If not provided, keep current worked hours
                $workedDecimal = max(($dtr->total_hours ?? 0) - ($dtr->added_time_from_note ?? 0), 0);
            }

            // Added time from note
            if ($request->filled('added_time_from_note')) {
                [$eh, $em] = explode(':', $request->added_time_from_note);
                $addedDecimal = ((int) $eh) + ((int) $em / 60);
            } else {
                // If not provided, keep current added time
                $addedDecimal = $dtr->added_time_from_note ?? 0;
            }

            // Total hours = Worked Hours + Added Time
            $totalDecimal = $workedDecimal + $addedDecimal;

            // Overtime is any hours beyond the standard 8:00
            $standardDecimal = 8.0;
            $overtimeDecimal = $totalDecimal > $standardDecimal
                ? $totalDecimal - $standardDecimal
                : 0;

            // Build update data - explicitly preserve all existing fields
            // Only update the fields we want to change
            $updateData = [
                'user_id' => $request->user_id,
                'date' => $request->date,
                'added_time_from_note' => $addedDecimal,
                'total_hours' => $totalDecimal,
                'overtime_hours' => $overtimeDecimal,
                'status' => $request->status,
            ];

            // Handle remarks - preserve existing if not provided or empty
            if ($request->has('remarks')) {
                $remarksValue = trim($request->remarks ?? '');
                // Only update if value is provided, otherwise preserve existing
                $updateData['remarks'] = $remarksValue !== '' ? $remarksValue : ($dtr->remarks ?? null);
            } else {
                // Field not in request, preserve existing
                $updateData['remarks'] = $dtr->remarks;
            }

            // Log before update for debugging
            Log::info('Updating student DTR', [
                'dtr_id' => $dtr->id,
                'update_data' => $updateData,
                'existing_data' => [
                    'user_id' => $dtr->user_id,
                    'date' => $dtr->date->format('Y-m-d'),
                    'total_hours' => $dtr->total_hours,
                    'added_time_from_note' => $dtr->added_time_from_note,
                    'status' => $dtr->status,
                    'remarks' => $dtr->remarks,
                ]
            ]);

            // IMPORTANT: Use update() method which only updates specified fields
            // This preserves all other fields (time_in, time_out, break_start, break_end, etc.)
            // Lock the record for update to prevent concurrent modifications
            $lockedDtr = Dtr::where('id', $dtrId)->lockForUpdate()->first();
            
            if (!$lockedDtr) {
                Log::error('DTR record does not exist before update!', [
                    'dtr_id' => $dtrId
                ]);
                throw new \Exception('DTR record not found. It may have been deleted.');
            }

            // Verify this is still a student DTR
            if (!$lockedDtr->user || $lockedDtr->user->role !== 'student') {
                throw new \Exception('DTR record does not belong to a student.');
            }

            // Perform the update using query builder to ensure we're updating the correct record
            // IMPORTANT: Use update() which only updates specified columns, preserving others
            Log::info('About to update DTR record', [
                'dtr_id' => $dtrId,
                'update_data' => $updateData,
            ]);
            
            $updated = Dtr::where('id', $dtrId)->update($updateData);
            
            Log::info('DTR update executed', [
                'dtr_id' => $dtrId,
                'updated' => $updated,
                'rows_affected' => $updated,
            ]);
            
            if (!$updated) {
                Log::error('DTR update returned false', [
                    'dtr_id' => $dtrId,
                    'update_data' => $updateData,
                    'original_data' => $originalData
                ]);
                throw new \Exception('Failed to update DTR record. No rows were affected.');
            }

            // Verify the record still exists after update
            $updatedDtr = Dtr::find($dtrId);
            if (!$updatedDtr) {
                Log::error('DTR record disappeared after update!', [
                    'dtr_id' => $dtrId,
                    'update_data' => $updateData,
                    'original_data' => $originalData,
                    'record_exists' => Dtr::where('id', $dtrId)->exists(),
                ]);
                throw new \Exception('DTR record was deleted during update. This should not happen.');
            }

            Log::info('DTR record verified after update', [
                'dtr_id' => $dtrId,
                'user_id' => $updatedDtr->user_id,
                'date' => $updatedDtr->date->format('Y-m-d'),
                'total_hours' => $updatedDtr->total_hours,
            ]);

            // Calculate and store weekly deficit
            $this->calculateAndStoreWeeklyDeficit($request->user_id, Carbon::parse($request->date));

            Log::info('Student DTR updated successfully', [
                'dtr_id' => $dtrId,
                'updated_data' => [
                    'user_id' => $updatedDtr->user_id,
                    'date' => $updatedDtr->date->format('Y-m-d'),
                    'total_hours' => $updatedDtr->total_hours,
                    'added_time_from_note' => $updatedDtr->added_time_from_note,
                    'status' => $updatedDtr->status,
                ]
            ]);

                if ($updatedDtr->user && $updatedDtr->user->role === 'student') {
                    app(StudentOjtPostCompletionService::class)->syncForStudentId((int) $updatedDtr->user_id, false);
                }

                return redirect('/admin/student-dtr')
                    ->with('success', 'Student DTR record updated successfully.');
            } catch (\Exception $e) {
                // Rollback is automatic in transaction
                Log::error('Student DTR update exception (inside transaction): ' . $e->getMessage(), [
                    'dtr_id' => $dtrId ?? null,
                    'trace' => $e->getTraceAsString(),
                ]);
                throw $e; // Re-throw to let outer catch handle it
            }
            }, 5); // 5 attempts for deadlock retry
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Student DTR update database error: ' . $e->getMessage(), [
                'dtr_id' => $dtr->id ?? null,
                'sql' => $e->getSql() ?? null,
                'bindings' => $e->getBindings() ?? null,
            ]);

            // Check if it's a unique constraint violation
            if (str_contains($e->getMessage(), 'UNIQUE constraint') || str_contains($e->getMessage(), 'Duplicate entry')) {
                return redirect()->back()
                    ->withErrors(['date' => 'A DTR record already exists for this student on this date.'])
                    ->withInput();
            }

            return redirect()->back()
                ->withErrors(['error' => 'Database error: ' . $e->getMessage()])
                ->withInput();
        } catch (\Exception $e) {
            Log::error('Student DTR update failed: ' . $e->getMessage(), [
                'dtr_id' => $dtr->id ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->back()
                ->withErrors(['error' => 'Failed to update student DTR record: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Remove the specified student DTR resource from storage.
     * Only full-access admins (super admins) can perform this action.
     */
    public function studentDestroy(Dtr $dtr)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;
        // Ensure the record belongs to a student
        if (!$dtr->user || $dtr->user->role !== 'student') {
            abort(404, 'DTR record not found for students.');
        }
        if ($allowedDepartmentIds !== null && !in_array($dtr->user->department_id, $allowedDepartmentIds, true)) {
            abort(403, 'Access denied. You cannot manage this student department.');
        }

        $currentUser = auth()->user();

        // Only super admins (full access) can delete student DTR records
        if (!$currentUser || !$currentUser->isSuperAdmin()) {
            abort(403, 'Only full-access admins can delete student DTR records.');
        }

        try {
            $userId = $dtr->user_id;
            $date = $dtr->date;

            $dtr->delete();

            // Recalculate weekly deficit after deletion
            $this->calculateAndStoreWeeklyDeficit($userId, Carbon::parse($date));

            return redirect('/admin/student-dtr')
                ->with('success', 'Student DTR record deleted successfully.');
        } catch (\Exception $e) {
            Log::error('Student DTR deletion failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to delete student DTR record: ' . $e->getMessage()]);
        }
    }

    /**
     * Bulk update student DTR records.
     */
    public function studentBulkUpdate(Request $request)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;
        $request->validate([
            'dtr_ids' => 'required|array',
            'dtr_ids.*' => 'required|integer|exists:dtrs,id',
            'worked_hours.*' => 'nullable|date_format:H:i',
            'total_hours.*' => 'nullable|date_format:H:i',
            'added_time_from_note.*' => 'nullable|date_format:H:i',
            'status.*' => 'nullable|in:present,absent,late,half_day,on_leave,travel',
            'remarks.*' => 'nullable|string|max:1000',
        ]);

        $dtrIds = $request->dtr_ids;

        if (empty($dtrIds)) {
            return redirect()->back()
                ->withErrors(['error' => 'No records selected.']);
        }

        // Get all DTR records and verify they belong to students
        $dtrs = Dtr::whereIn('id', $dtrIds)
            ->whereHas('user', function($q) use ($allowedDepartmentIds) {
                $q->where('role', 'student');
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
            })
            ->get();

        if ($dtrs->isEmpty()) {
            return redirect()->back()
                ->withErrors(['error' => 'No valid student DTR records found.']);
        }

        $updatedCount = 0;
        $affectedUsers = [];

        try {
            foreach ($dtrs as $dtr) {
                $updateData = [];
                $needsRecalculation = false;
                $dtrId = $dtr->id;

                // Get worked hours and added time for this specific record
                $workedDecimal = null;
                $addedDecimal = null;

                // Update worked hours if provided for this specific record
                if ($request->has("worked_hours.{$dtrId}") && $request->filled("worked_hours.{$dtrId}")) {
                    $workedHoursInput = $request->input("worked_hours.{$dtrId}");
                    [$h, $m] = explode(':', $workedHoursInput);
                    $workedDecimal = ((int) $h) + ((int) $m / 60);
                } else {
                    // Keep current worked hours
                    $workedDecimal = max(($dtr->total_hours ?? 0) - ($dtr->added_time_from_note ?? 0), 0);
                }

                // Update added time if provided for this specific record
                if ($request->has("added_time_from_note.{$dtrId}") && $request->filled("added_time_from_note.{$dtrId}")) {
                    $addedTimeInput = $request->input("added_time_from_note.{$dtrId}");
                    [$eh, $em] = explode(':', $addedTimeInput);
                    $addedDecimal = ((int) $eh) + ((int) $em / 60);
                } else {
                    // Keep current added time
                    $addedDecimal = $dtr->added_time_from_note ?? 0;
                }

                // Calculate total hours
                $totalDecimal = $workedDecimal + $addedDecimal;
                
                // Build update data - only include fields we want to change
                $updateData = [
                    'added_time_from_note' => $addedDecimal,
                    'total_hours' => $totalDecimal,
                ];
                
                // Calculate overtime
                $standardDecimal = 8.0;
                $updateData['overtime_hours'] = $totalDecimal > $standardDecimal
                    ? $totalDecimal - $standardDecimal
                    : 0;
                
                $needsRecalculation = true;

                // Update status if provided for this specific record (only if not empty)
                if ($request->has("status.{$dtrId}") && $request->filled("status.{$dtrId}")) {
                    $updateData['status'] = $request->input("status.{$dtrId}");
                }
                // If status not provided, don't include it - preserve existing

                // Update remarks if provided for this specific record
                if ($request->has("remarks.{$dtrId}")) {
                    $remarksValue = trim($request->input("remarks.{$dtrId}", ''));
                    // Only update if value is provided, otherwise preserve existing
                    $updateData['remarks'] = $remarksValue !== '' ? $remarksValue : ($dtr->remarks ?? null);
                }
                // If remarks not provided, don't include it - preserve existing

                // Use fill() and save() to ensure only specified fields are updated
                // This preserves time_in, time_out, break_start, break_end, and other fields
                $dtr->fill($updateData);
                $dtr->save();
                
                $updatedCount++;
                
                if ($needsRecalculation) {
                    $affectedUsers[$dtr->user_id] = $dtr->date;
                }
            }

            // Recalculate weekly deficits for affected users
            foreach ($affectedUsers as $userId => $date) {
                $this->calculateAndStoreWeeklyDeficit($userId, Carbon::parse($date));
            }

            return redirect('/admin/student-dtr')
                ->with('success', "Successfully updated {$updatedCount} record(s).");
        } catch (\Exception $e) {
            Log::error('Bulk update failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to update records: ' . $e->getMessage()]);
        }
    }

    /**
     * Bulk delete student DTR records.
     */
    public function studentBulkDelete(Request $request)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;
        $currentUser = auth()->user();

        // Only super admins (full access) can delete student DTR records
        if (!$currentUser || !$currentUser->isSuperAdmin()) {
            abort(403, 'Only full-access admins can delete student DTR records.');
        }

        $request->validate([
            'dtr_ids' => 'required|array',
            'dtr_ids.*' => 'required|integer|exists:dtrs,id',
        ]);

        // Get all DTR records and verify they belong to students
        $dtrs = Dtr::whereIn('id', $request->dtr_ids)
            ->whereHas('user', function($q) use ($allowedDepartmentIds) {
                $q->where('role', 'student');
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
            })
            ->get();

        if ($dtrs->isEmpty()) {
            return redirect()->back()
                ->withErrors(['error' => 'No valid student DTR records found.']);
        }

        $deletedCount = 0;
        $affectedUsers = [];

        try {
            foreach ($dtrs as $dtr) {
                $userId = $dtr->user_id;
                $date = $dtr->date;
                
                $dtr->delete();
                $deletedCount++;
                
                $affectedUsers[$userId] = $date;
            }

            // Recalculate weekly deficits for affected users
            foreach ($affectedUsers as $userId => $date) {
                $this->calculateAndStoreWeeklyDeficit($userId, Carbon::parse($date));
            }

            return redirect('/admin/student-dtr')
                ->with('success', "Successfully deleted {$deletedCount} record(s).");
        } catch (\Exception $e) {
            Log::error('Bulk delete failed: ' . $e->getMessage());

            return redirect()->back()
                ->withErrors(['error' => 'Failed to delete records: ' . $e->getMessage()]);
        }
    }

    /**
     * Export student DTR records as PDF.
     */
    public function studentExportPdf(Request $request)
    {
        // Check if user has student_management permission or is admin
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->canAccessStudentManagement()) {
            abort(403, 'Access denied. You do not have permission to perform this action.');
        }
        $allowedDepartmentIds = $user->canAccessStudentManagement()
            ? $user->getAllowedStudentDepartmentIds()
            : null;
        $search = trim((string) $request->input('search', ''));

        $query = Dtr::with(['user.university'])
            ->whereHas('user', function ($q) use ($allowedDepartmentIds, $request, $search) {
                $q->where('role', 'student')
                    ->where('is_active', true);
                if ($allowedDepartmentIds !== null) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                }
                if ($request->filled('university_id')) {
                    $q->where('university_id', $request->university_id);
                }
                if ($search !== '') {
                    $this->applyStudentUserSearch($q, $search);
                }
            });

        // Filter by university
        $selectedUniversity = null;
        if ($request->filled('university_id')) {
            $selectedUniversity = University::find($request->university_id);
        }

        // Filter by student
        $selectedStudent = null;
        $exportStudentId = RequestQueryInteger::positiveInt($request, 'student_id');
        if ($exportStudentId !== null) {
            $selectedStudentQuery = User::where('id', $exportStudentId)
                ->where('role', 'student')
                ->where('is_active', true);
            if ($allowedDepartmentIds !== null) {
                $selectedStudentQuery->whereIn('department_id', $allowedDepartmentIds);
            }
            $selectedStudent = $selectedStudentQuery->first();
            if ($selectedStudent) {
                $query->where('user_id', $selectedStudent->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Filter by date range
        $dateFrom = $request->filled('date_from') ? $request->date_from : null;
        $dateTo = $request->filled('date_to') ? $request->date_to : null;

        if ($dateFrom) {
            $query->whereDate('date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('date', '<=', $dateTo);
        }

        // Filter by status
        $selectedStatus = null;
        if ($request->filled('status')) {
            $selectedStatus = (string) $request->status;
            $query->where('status', $request->status);
        }

        $dtrs = $query->orderBy('date', 'asc')
            ->orderBy('user_id')
            ->get();

        $dtrs = $this->filterDtrCollectionToActiveUsers($dtrs);

        // Approved overtime from leave requests (only count approved overtime requests)
        $parsedDateFrom = $dateFrom ? Carbon::parse($dateFrom) : ($dtrs->min('date') ? $dtrs->min('date')->copy() : null);
        $parsedDateTo = $dateTo ? Carbon::parse($dateTo) : ($dtrs->max('date') ? $dtrs->max('date')->copy() : null);
        if ($parsedDateFrom && $parsedDateTo && $parsedDateFrom->gt($parsedDateTo)) {
            [$parsedDateFrom, $parsedDateTo] = [$parsedDateTo, $parsedDateFrom];
        }

        $overtimeMap = [];
        if ($parsedDateFrom && $parsedDateTo) {
            $overtimeRequests = LeaveRequest::where('type', 'overtime')
                ->where('status', 'approved')
                ->whereHas('user', function ($q) {
                    $q->whereIn('role', UserRoles::EMPLOYEE_DTR);
                })
                ->whereDate('start_date', '<=', $parsedDateTo->toDateString())
                ->where(function ($q) use ($parsedDateFrom) {
                    $q->whereNull('end_date')
                      ->orWhereDate('end_date', '>=', $parsedDateFrom->toDateString());
                })
                ->get();

            foreach ($overtimeRequests as $ot) {
                $start = Carbon::parse($ot->start_date);
                $end = $ot->end_date ? Carbon::parse($ot->end_date) : $start->copy();
                $days = $start->diffInDays($end) + 1;
                $totalHours = (float) ($ot->overtime_hours ?? 0);
                $hoursPerDay = $days > 0 ? $totalHours / $days : $totalHours;

                $current = $start->copy();
                while ($current <= $end) {
                    $dateKey = $current->toDateString();
                    $overtimeMap[$ot->user_id][$dateKey] = ($overtimeMap[$ot->user_id][$dateKey] ?? 0) + $hoursPerDay;
                    $current->addDay();
                }
            }
        }

        // Override overtime_hours to only include approved overtime
        foreach ($dtrs as $dtr) {
            $dateKey = $dtr->date->toDateString();
            $dtr->overtime_hours = $overtimeMap[$dtr->user_id][$dateKey] ?? 0;
        }

        // Calculate totals
        $totalHours = 0;
        $totalOvertime = 0;
        $totalRecords = $dtrs->count();

        foreach ($dtrs as $dtr) {
            $totalHours += ($dtr->total_hours ?? 0);
            $totalOvertime += ($dtr->overtime_hours ?? 0);
        }

        // Format totals
        $totalMinutes = (int) round($totalHours * 60);
        $totalH = intdiv($totalMinutes, 60);
        $totalM = $totalMinutes % 60;
        $totalHoursFormatted = sprintf('%02d:%02d', $totalH, $totalM);

        $totalOvertimeMinutes = (int) round($totalOvertime * 60);
        $totalOvertimeH = intdiv($totalOvertimeMinutes, 60);
        $totalOvertimeM = $totalOvertimeMinutes % 60;
        $totalOvertimeFormatted = sprintf('%02d:%02d', $totalOvertimeH, $totalOvertimeM);

        // Group by student for better organization
        $groupedByStudent = [];
        foreach ($dtrs as $dtr) {
            $studentId = $dtr->user_id;
            if (!isset($groupedByStudent[$studentId])) {
                $groupedByStudent[$studentId] = [
                    'student' => $dtr->user,
                    'records' => [],
                    'total_hours' => 0,
                    'total_overtime' => 0,
                ];
            }
            $groupedByStudent[$studentId]['records'][] = $dtr;
            $groupedByStudent[$studentId]['total_hours'] += ($dtr->total_hours ?? 0);
            $groupedByStudent[$studentId]['total_overtime'] += ($dtr->overtime_hours ?? 0);
        }

        // Format student totals
        foreach ($groupedByStudent as &$group) {
            $studentTotalMinutes = (int) round($group['total_hours'] * 60);
            $studentTotalH = intdiv($studentTotalMinutes, 60);
            $studentTotalM = $studentTotalMinutes % 60;
            $group['total_hours_formatted'] = sprintf('%02d:%02d', $studentTotalH, $studentTotalM);

            $studentOvertimeMinutes = (int) round($group['total_overtime'] * 60);
            $studentOvertimeH = intdiv($studentOvertimeMinutes, 60);
            $studentOvertimeM = $studentOvertimeMinutes % 60;
            $group['total_overtime_formatted'] = sprintf('%02d:%02d', $studentOvertimeH, $studentOvertimeM);
        }

        $data = [
            'dtrs' => $dtrs,
            'groupedByStudent' => $groupedByStudent,
            'totalRecords' => $totalRecords,
            'totalHoursFormatted' => $totalHoursFormatted,
            'totalOvertimeFormatted' => $totalOvertimeFormatted,
            'dateFrom' => $dateFrom ? Carbon::parse($dateFrom)->format('F d, Y') : 'All Time',
            'dateTo' => $dateTo ? Carbon::parse($dateTo)->format('F d, Y') : 'All Time',
            'selectedStudent' => $selectedStudent,
            'selectedUniversity' => $selectedUniversity,
        ];

        $pdf = Pdf::loadView('admin.dtr.student-export-pdf', $data)->setPaper('a4', 'landscape');

        $filename = 'student_dtr_export_' . ($dateFrom ? Carbon::parse($dateFrom)->format('Y-m-d') : 'all') . '_' . ($dateTo ? Carbon::parse($dateTo)->format('Y-m-d') : 'all') . '.pdf';
        return $pdf->download($filename);
    }

    /**
     * Export employee DTR records as PDF.
     */
    public function exportPdf(Request $request)
    {
        $user = auth()->user();
        $selectedStatus = null;
        $excludeWeekends = $this->exportPdfExcludesWeekends($request);

        $query = Dtr::with('user')
            ->whereHas('user', function($q) {
                $q->whereIn('role', UserRoles::EMPLOYEE_DTR)
                    ->where('is_active', true);
            });

        // Apply department restrictions if user has Employee Management with restrictions
        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $query->whereHas('user', function($q) use ($allowedDepartmentIds) {
                    $q->whereIn('department_id', $allowedDepartmentIds);
                });
            }
        }

        // Filter by department (user-selected filter)
        $selectedDepartment = null;
        if ($request->filled('department_id')) {
            $selectedDeptId = $request->department_id;
            if ($user->canManageDepartment($selectedDeptId)) {
                $selectedDepartment = Department::find($selectedDeptId);
                $query->whereHas('user', function($q) use ($selectedDeptId) {
                    $q->where('department_id', $selectedDeptId);
                });
            }
        }

        // Filter by employee
        $selectedEmployee = null;
        $exportEmployeeId = RequestQueryInteger::positiveInt($request, 'employee_id');
        if ($exportEmployeeId !== null) {
            $selectedEmployee = User::where('id', $exportEmployeeId)
                ->whereIn('role', UserRoles::EMPLOYEE_DTR)
                ->where('is_active', true)
                ->first();
            if ($selectedEmployee) {
                $query->where('user_id', $selectedEmployee->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Filter by date range
        $dateFrom = $request->filled('date_from') ? $request->date_from : null;
        $dateTo = $request->filled('date_to') ? $request->date_to : null;

        if ($dateFrom) {
            $query->whereDate('date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('date', '<=', $dateTo);
        }

        // Filter by status
        if ($request->filled('status')) {
            $selectedStatus = (string) $request->status;
            $query->where('status', $request->status);
        }

        $dtrs = $query->orderBy('date', 'asc')
            ->orderBy('user_id')
            ->get();

        $dtrs = $this->filterDtrCollectionToActiveUsers($dtrs);
        $dtrs = $this->filterDtrCollectionByWeekendExportPolicy($dtrs, $excludeWeekends);

        // Employees in current PDF scope (respecting restrictions and filters),
        // used to ensure all weekdays are present in the export.
        $employeesQuery = User::employeeDtrSubjects()
            ->where('is_active', true);

        if ($user->canAccessEmployeeManagement()) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $employeesQuery->whereIn('department_id', $allowedDepartmentIds);
            }
        }

        if ($request->filled('department_id')) {
            $selectedDeptId = $request->department_id;
            if ($user->canManageDepartment($selectedDeptId)) {
                $employeesQuery->where('department_id', $selectedDeptId);
            }
        }

        if ($exportEmployeeId !== null) {
            $employeesQuery->where('id', $exportEmployeeId);
        }

        $employeesForPdf = $employeesQuery->with('department')->orderBy('name')->get();

        // Build a concrete range for PDF row completion.
        // Priority:
        // 1) user-provided date_from/date_to
        // 2) min/max date from current result set
        // 3) current week (if completely empty)
        $fillDateFrom = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : null;
        $fillDateTo = $dateTo ? Carbon::parse($dateTo)->startOfDay() : null;

        if (!$fillDateFrom || !$fillDateTo) {
            if ($dtrs->isNotEmpty()) {
                $minDate = $dtrs->min('date');
                $maxDate = $dtrs->max('date');
                $fillDateFrom = $fillDateFrom ?: Carbon::parse($minDate)->startOfDay();
                $fillDateTo = $fillDateTo ?: Carbon::parse($maxDate)->startOfDay();
            } else {
                $fillDateFrom = $fillDateFrom ?: Carbon::today()->startOfWeek();
                $fillDateTo = $fillDateTo ?: Carbon::today()->endOfWeek();
            }
        }

        if ($fillDateFrom->gt($fillDateTo)) {
            [$fillDateFrom, $fillDateTo] = [$fillDateTo, $fillDateFrom];
        }

        // If user explicitly provided a date filter, respect exact boundaries.
        // Only auto-expand to full week when no date filters are provided.
        if (!$request->filled('date_from') && !$request->filled('date_to')) {
            $fillDateFrom = $fillDateFrom->copy()->startOfWeek();
            $fillDateTo = $fillDateTo->copy()->endOfWeek();
        }

        // Include all weekdays in the concrete range:
        // - HOLIDAY if marked on System → Calendar (auto 8:00)
        // - ABSENT for employees missing an entry otherwise
        if ($employeesForPdf->isNotEmpty()) {
            $existingMap = [];

            foreach ($dtrs as $dtr) {
                $dateKey = $dtr->date->format('Y-m-d');
                $existingMap[$dtr->user_id][$dateKey] = true;
            }

            $holidayMap = DtrHolidayCalendar::mapForRange($fillDateFrom, $fillDateTo);
            DtrHolidayCalendar::applyRegularHolidayCreditsToCollection($dtrs, $holidayMap);

            $syntheticEntries = collect();
            $period = CarbonPeriod::create($fillDateFrom, $fillDateTo);
            foreach ($period as $day) {
                if ($day->isWeekend()) {
                    continue;
                }

                $dateKey = $day->format('Y-m-d');

                foreach ($employeesForPdf as $employeeModel) {
                    $employeeId = $employeeModel->id;
                    if (isset($existingMap[$employeeId][$dateKey])) {
                        continue;
                    }

                    $attributes = DtrHolidayCalendar::missingDayAttributes($day, $holidayMap[$dateKey] ?? null, (int) $employeeId);
                    if ($selectedStatus !== null && $selectedStatus !== $attributes['status']) {
                        continue;
                    }

                    $entry = new Dtr([
                        'user_id' => $employeeId,
                        'date' => $day->copy(),
                    ] + $attributes);
                    $entry->is_synthetic = true;
                    $entry->setRelation('user', $employeeModel);
                    $syntheticEntries->push($entry);
                }
            }

            if ($syntheticEntries->isNotEmpty()) {
                $dtrs = $dtrs->merge($syntheticEntries)
                    ->sortBy([
                        ['date', 'asc'],
                        ['user_id', 'asc'],
                    ])->values();
            }
        }

        // Calculate totals
        $totalHours = 0;
        $totalOvertime = 0;
        $totalRecords = $dtrs->count();

        foreach ($dtrs as $dtr) {
            $totalHours += ($dtr->total_hours ?? 0);
            $totalOvertime += ($dtr->overtime_hours ?? 0);
        }

        // Format totals
        $totalMinutes = (int) round($totalHours * 60);
        $totalH = intdiv($totalMinutes, 60);
        $totalM = $totalMinutes % 60;
        $totalHoursFormatted = sprintf('%02d:%02d', $totalH, $totalM);

        $totalOvertimeMinutes = (int) round($totalOvertime * 60);
        $totalOvertimeH = intdiv($totalOvertimeMinutes, 60);
        $totalOvertimeM = $totalOvertimeMinutes % 60;
        $totalOvertimeFormatted = sprintf('%02d:%02d', $totalOvertimeH, $totalOvertimeM);

        // Calculate total deficit hours for the date range
        // Calculate deficit directly from DTR records grouped by week
        $totalDeficitHours = 0;
        $totalOvertimeFromCompletedWeeks = 0; // Only count overtime from approved leave requests
        if ($dateFrom && $dateTo) {
            $today = Carbon::today();

            // Group DTR records by employee and week
            $weeklyGroups = [];
            foreach ($dtrs as $dtr) {
                $weekStart = $dtr->date->copy()->startOfWeek();
                $weekEnd = $dtr->date->copy()->endOfWeek();
                $weekKey = $dtr->user_id . '_' . $weekStart->toDateString() . '_' . $weekEnd->toDateString();

                // Only calculate deficit for completed weeks (not current week)
                if ($today->gt($weekEnd)) {
                    if (!isset($weeklyGroups[$weekKey])) {
                        $weeklyGroups[$weekKey] = [
                            'user_id' => $dtr->user_id,
                            'week_start' => $weekStart,
                            'week_end' => $weekEnd,
                            'total_hours' => 0,
                        ];
                    }
                    $weeklyGroups[$weekKey]['total_hours'] += ($dtr->total_hours ?? 0);
                }
            }

            // Calculate deficit per week: max(0, 40 hours - weekly total)
            foreach ($weeklyGroups as $weekGroup) {
                $weeklyBaseHours = 40.0;
                $weeklyDeficit = max(0, $weeklyBaseHours - $weekGroup['total_hours']);
                $totalDeficitHours += $weeklyDeficit;
            }

            // Get approved overtime leave requests for the date range (overtime balance is ONLY from approved leave requests)
            $employeeIds = $dtrs->pluck('user_id')->unique();
            $approvedOvertimeRequests = LeaveRequest::whereIn('user_id', $employeeIds)
                ->where('type', 'overtime')
                ->where('status', 'approved')
                ->whereDate('start_date', '>=', $dateFrom)
                ->whereDate('start_date', '<=', $dateTo)
                ->whereDate('start_date', '<=', $today) // completed weeks only
                ->get();

            $overtimeFromLeavesMinutes = 0;
            foreach ($approvedOvertimeRequests as $otRequest) {
                $raw = $otRequest->reason ?? '';
                if (preg_match('/Total Overtime Hours:\s*([0-9]{2}:[0-9]{2})/', $raw, $m)) {
                    [$h, $mPart] = array_map('intval', explode(':', $m[1]));
                    $overtimeFromLeavesMinutes += $h * 60 + $mPart;
                }
            }

            $totalOvertimeFromCompletedWeeks = $overtimeFromLeavesMinutes / 60;
        } else {
            // If no date range, get all approved overtime leave requests
            $employeeIds = $dtrs->pluck('user_id')->unique();
            $today = Carbon::today();
            $approvedOvertimeRequests = LeaveRequest::whereIn('user_id', $employeeIds)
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

            $totalOvertimeFromCompletedWeeks = $overtimeFromLeavesMinutes / 60;
        }

        // Format deficit
        $totalDeficitMinutes = (int) round($totalDeficitHours * 60);
        $totalDeficitH = intdiv($totalDeficitMinutes, 60);
        $totalDeficitM = $totalDeficitMinutes % 60;
        $totalDeficitFormatted = sprintf('%02d:%02d', $totalDeficitH, $totalDeficitM);

        // Calculate balance overtime: Deficit - Overtime (from completed weeks only)
        $balanceOvertimeHours = $totalOvertimeFromCompletedWeeks - $totalDeficitHours;
        $balanceOvertimeMinutes = (int) round(abs($balanceOvertimeHours) * 60);
        $balanceOvertimeH = intdiv($balanceOvertimeMinutes, 60);
        $balanceOvertimeM = $balanceOvertimeMinutes % 60;
        $balanceOvertimeFormatted = ($balanceOvertimeHours < 0 ? '-' : '') . sprintf('%02d:%02d', $balanceOvertimeH, $balanceOvertimeM);
        $isBalanceNegative = $balanceOvertimeHours < 0;

        // Get approved leave requests (excluding overtime type) for the date range
        $leaveRequestMap = [];
        $travelRequestMap = [];
        if ($dateFrom && $dateTo) {
            $employeeIds = $dtrs->pluck('user_id')->unique();
            
            // Get all approved leave requests (excluding overtime type)
            $approvedLeaves = LeaveRequest::whereIn('user_id', $employeeIds)
                ->where('status', 'approved')
                ->where('type', '!=', 'overtime') // Exclude overtime type
                ->coveringCalendarDays() // Convert to Cash has no leave dates: no leave hours on the DTR
                ->whereDate('start_date', '<=', $dateTo)
                ->where(function ($q) use ($dateFrom) {
                    $q->whereNull('end_date')
                      ->orWhereDate('end_date', '>=', $dateFrom);
                })
                ->get();

            foreach ($approvedLeaves as $leave) {
                $start = Carbon::parse($leave->start_date);
                $end = $leave->end_date ? Carbon::parse($leave->end_date) : $start->copy();
                $period = new \Carbon\CarbonPeriod($start, $end);
                foreach ($period as $day) {
                    if ($excludeWeekends && $day->isWeekend()) {
                        continue;
                    }
                    if (! \App\Support\ParentalLeave::countsDate($leave->type, $day)) {
                        continue;
                    }
                    $dateKey = $day->format('Y-m-d');
                    if ($leave->type === 'travel') {
                        DtrApprovedLeaveRemark::assignLatestLeaveRequestForDate($travelRequestMap, $leave->user_id, $dateKey, $leave);
                    } else {
                        DtrApprovedLeaveRemark::assignLatestLeaveRequestForDate($leaveRequestMap, $leave->user_id, $dateKey, $leave);
                    }
                }
            }
        } else {
            // If no date range, get all approved leave requests
            $employeeIds = $dtrs->pluck('user_id')->unique();
            $approvedLeaves = LeaveRequest::whereIn('user_id', $employeeIds)
                ->where('status', 'approved')
                ->where('type', '!=', 'overtime')
                ->coveringCalendarDays()
                ->get();

            foreach ($approvedLeaves as $leave) {
                $start = Carbon::parse($leave->start_date);
                $end = $leave->end_date ? Carbon::parse($leave->end_date) : $start->copy();
                $period = new \Carbon\CarbonPeriod($start, $end);
                foreach ($period as $day) {
                    if ($excludeWeekends && $day->isWeekend()) {
                        continue;
                    }
                    if (! \App\Support\ParentalLeave::countsDate($leave->type, $day)) {
                        continue;
                    }
                    $dateKey = $day->format('Y-m-d');
                    if ($leave->type === 'travel') {
                        DtrApprovedLeaveRemark::assignLatestLeaveRequestForDate($travelRequestMap, $leave->user_id, $dateKey, $leave);
                    } else {
                        DtrApprovedLeaveRemark::assignLatestLeaveRequestForDate($leaveRequestMap, $leave->user_id, $dateKey, $leave);
                    }
                }
            }
        }

        // Create a map of DTR records by employee and date for quick lookup
        $dtrMapByEmployeeAndDate = [];
        foreach ($dtrs as $dtr) {
            $employeeId = $dtr->user_id;
            $dateKey = $dtr->date->format('Y-m-d');
            if (!isset($dtrMapByEmployeeAndDate[$employeeId])) {
                $dtrMapByEmployeeAndDate[$employeeId] = [];
            }
            $dtrMapByEmployeeAndDate[$employeeId][$dateKey] = $dtr;
        }
        
        // Group by employee for better organization.
        // Seed with all scoped employees so no employee/weekdays disappear in PDF.
        $groupedByEmployee = [];
        foreach ($employeesForPdf as $employeeModel) {
            $groupedByEmployee[$employeeModel->id] = [
                'employee' => $employeeModel,
                'records' => [],
                'total_hours' => 0,
                'total_overtime' => 0,
            ];
        }

        foreach ($dtrs as $dtr) {
            $employeeId = $dtr->user_id;
            if (!isset($groupedByEmployee[$employeeId])) {
                $groupedByEmployee[$employeeId] = [
                    'employee' => $dtr->user,
                    'records' => [],
                    'total_hours' => 0,
                    'total_overtime' => 0,
                ];
            }
            // Attach leave request and travel request info to each DTR record
            $dateKey = $dtr->date->format('Y-m-d');
            $dtr->leave_request = $leaveRequestMap[$employeeId][$dateKey] ?? null;
            $dtr->travel_request = $travelRequestMap[$employeeId][$dateKey] ?? null;

            $groupedByEmployee[$employeeId]['records'][] = $dtr;
            $groupedByEmployee[$employeeId]['total_hours'] += ($dtr->total_hours ?? 0);
            $groupedByEmployee[$employeeId]['total_overtime'] += ($dtr->overtime_hours ?? 0);
        }

        // Keep per-employee record list deterministic and date-complete ordering.
        foreach ($groupedByEmployee as &$group) {
            usort($group['records'], function ($a, $b) {
                return strcmp($a->date->format('Y-m-d'), $b->date->format('Y-m-d'));
            });
        }
        unset($group);

        // Ensure each employee export section includes all weekdays in range.
        // Missing weekdays are labeled HOLIDAY (admin calendar) or ABSENT.
        $holidayMap = DtrHolidayCalendar::mapForRange($fillDateFrom, $fillDateTo);

        foreach ($groupedByEmployee as &$group) {
            $exportPeriod = CarbonPeriod::create($fillDateFrom, $fillDateTo);
            $recordMap = [];
            foreach (($group['records'] ?? []) as $rec) {
                $recordMap[$rec->date->format('Y-m-d')] = $rec;
            }

            foreach ($exportPeriod as $day) {
                if ($day->isWeekend()) {
                    continue;
                }

                $dateKey = $day->format('Y-m-d');
                if (isset($recordMap[$dateKey])) {
                    DtrHolidayCalendar::applyRegularHolidayToRecordIfEligible(
                        $recordMap[$dateKey],
                        $holidayMap[$dateKey] ?? null
                    );
                    DtrHolidayCalendar::applyRegularHolidayAsLeaveCredit($recordMap[$dateKey], $holidayMap[$dateKey] ?? null);
                    continue;
                }

                $attributes = DtrHolidayCalendar::missingDayAttributes($day, $holidayMap[$dateKey] ?? null, (int) $group['employee']->id);
                if ($selectedStatus !== null && $selectedStatus !== $attributes['status']) {
                    continue;
                }
                $synthetic = new Dtr([
                    'user_id' => $group['employee']->id,
                    'date' => $day->copy(),
                ] + $attributes);
                $synthetic->is_synthetic = true;
                $synthetic->setRelation('user', $group['employee']);
                DtrHolidayCalendar::applyRegularHolidayAsLeaveCredit($synthetic, $holidayMap[$dateKey] ?? null);
                $group['records'][] = $synthetic;
            }

            usort($group['records'], function ($a, $b) {
                return strcmp($a->date->format('Y-m-d'), $b->date->format('Y-m-d'));
            });

            if ($excludeWeekends) {
                $group['records'] = array_values(array_filter(
                    $group['records'] ?? [],
                    function ($rec) {
                        return ! Carbon::parse($rec->date)->isWeekend();
                    }
                ));
            }
        }
        unset($group);

        // Format employee totals and calculate per-employee deficit and balance
        foreach ($groupedByEmployee as &$group) {
            $employee = $group['employee'];
            $employeeId = $employee->id;

            // Summary total: capped at 8:00 per record (overtime excluded from this count).
            $group['total_hours'] = \App\Support\DtrEmployeeAttendance::sumCountableHoursForRecords(
                $group['records'] ?? []
            );
            $group['total_overtime'] = 0;
            foreach (($group['records'] ?? []) as $record) {
                $group['total_overtime'] += ($record->overtime_hours ?? 0);
            }

            // Add hours from approved leave records (without DTR entries or with 0 hours)
            $leaveHoursToAdd = 0;
            $leaveOvertimeToAdd = 0;
            
            if (isset($leaveRequestMap[$employeeId])) {
                foreach ($leaveRequestMap[$employeeId] as $dateKey => $leave) {
                    if ($leave->status !== 'approved') {
                        continue;
                    }
                    
                    // Check if DTR exists for this date
                    $hasDtr = false;
                    $dtrRecord = null;
                    if (isset($dtrMapByEmployeeAndDate[$employeeId][$dateKey])) {
                        $dtrRecord = $dtrMapByEmployeeAndDate[$employeeId][$dateKey];
                        $hasDtr = true;
                    } else {
                        // Also check in employeeGroup records
                        foreach ($group['records'] as $dtr) {
                            if ($dtr->date->format('Y-m-d') === $dateKey) {
                                $dtrRecord = $dtr;
                                $hasDtr = true;
                                break;
                            }
                        }
                    }
                    
                    // Work From Home should only use actual imported DTR hours.
                    if ($leave->type === 'work_from_home') {
                        continue;
                    }

                    // Add hours if no DTR exists OR if DTR exists but has 0 hours
                    if (!$hasDtr || ($dtrRecord && ($dtrRecord->total_hours ?? 0) == 0)) {
                        if ($dtrRecord && ($dtrRecord->total_hours ?? 0) > 0) {
                            $leaveHoursToAdd += \App\Support\DtrEmployeeAttendance::effectiveDailyTotal($dtrRecord);
                            $leaveOvertimeToAdd += ($dtrRecord->overtime_hours ?? 0);
                        } else {
                            // Default to 8 hours for approved leave
                            $leaveHoursToAdd += 8.0;
                        }
                    }
                }
            }
            
            // Add hours from approved travel records (without DTR entries or with 0 hours)
            if (isset($travelRequestMap[$employeeId])) {
                foreach ($travelRequestMap[$employeeId] as $dateKey => $travel) {
                    if ($travel->status !== 'approved') {
                        continue;
                    }
                    
                    // Check if DTR exists for this date
                    $hasDtr = false;
                    $dtrRecord = null;
                    if (isset($dtrMapByEmployeeAndDate[$employeeId][$dateKey])) {
                        $dtrRecord = $dtrMapByEmployeeAndDate[$employeeId][$dateKey];
                        $hasDtr = true;
                    } else {
                        // Also check in employeeGroup records
                        foreach ($group['records'] as $dtr) {
                            if ($dtr->date->format('Y-m-d') === $dateKey) {
                                $dtrRecord = $dtr;
                                $hasDtr = true;
                                break;
                            }
                        }
                    }
                    
                    // Add hours if no DTR exists OR if DTR exists but has 0 hours
                    if (!$hasDtr || ($dtrRecord && ($dtrRecord->total_hours ?? 0) == 0)) {
                        if ($dtrRecord && ($dtrRecord->total_hours ?? 0) > 0) {
                            $leaveHoursToAdd += \App\Support\DtrEmployeeAttendance::effectiveDailyTotal($dtrRecord);
                            $leaveOvertimeToAdd += ($dtrRecord->overtime_hours ?? 0);
                        } else {
                            // Default to 8 hours for approved travel
                            $leaveHoursToAdd += 8.0;
                        }
                    }
                }
            }
            
            // Add leave/travel hours to employee totals
            $group['total_hours'] += $leaveHoursToAdd;
            $group['total_overtime'] += $leaveOvertimeToAdd;

            $employeeTotalMinutes = (int) round($group['total_hours'] * 60);
            $employeeTotalH = intdiv($employeeTotalMinutes, 60);
            $employeeTotalM = $employeeTotalMinutes % 60;
            $group['total_hours_formatted'] = sprintf('%02d:%02d', $employeeTotalH, $employeeTotalM);

            $employeeOvertimeMinutes = (int) round($group['total_overtime'] * 60);
            $employeeOvertimeH = intdiv($employeeOvertimeMinutes, 60);
            $employeeOvertimeM = $employeeOvertimeMinutes % 60;
            $group['total_overtime_formatted'] = sprintf('%02d:%02d', $employeeOvertimeH, $employeeOvertimeM);

            // Deficit: (records × 08:00) − sum of capped Total Hours column values (minute math).
            $employeeDeficitMinutes = \App\Support\DtrEmployeeAttendance::periodAttendanceDeficitMinutes(
                $group['records'] ?? []
            );
            $employeeDeficitHours = $employeeDeficitMinutes / 60.0;

            // Keep existing overtime balance computation for display context.
            $employeeOvertimeFromCompletedWeeks = 0;
            if ($dateFrom && $dateTo) {
                $today = Carbon::today();

                // Get approved overtime leave requests for this employee in the date range
                $approvedOvertimeRequests = LeaveRequest::where('user_id', $employee->id)
                    ->where('type', 'overtime')
                    ->where('status', 'approved')
                    ->whereDate('start_date', '>=', $dateFrom)
                    ->whereDate('start_date', '<=', $dateTo)
                    ->whereDate('start_date', '<=', $today) // completed weeks only
                    ->get();

                $overtimeFromLeavesMinutes = 0;
                foreach ($approvedOvertimeRequests as $otRequest) {
                    $raw = $otRequest->reason ?? '';
                    if (preg_match('/Total Overtime Hours:\s*([0-9]{2}:[0-9]{2})/', $raw, $m)) {
                        [$h, $mPart] = array_map('intval', explode(':', $m[1]));
                        $overtimeFromLeavesMinutes += $h * 60 + $mPart;
                    }
                }

                $employeeOvertimeFromCompletedWeeks = $overtimeFromLeavesMinutes / 60;
            } else {
                // If no date range, get all approved overtime leave requests for this employee
                $today = Carbon::today();
                $approvedOvertimeRequests = LeaveRequest::where('user_id', $employee->id)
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

                $employeeOvertimeFromCompletedWeeks = $overtimeFromLeavesMinutes / 60;
            }

            $group['attendance_log_deficit_minutes'] = $employeeDeficitMinutes;
            $group['total_deficit_formatted'] = \App\Support\DtrEmployeeAttendance::formatMinutesAsHoursWithMinuteCount(
                $employeeDeficitMinutes
            );
            $group['attendance_log_complete'] = $employeeDeficitMinutes <= 0;
            $group['attendance_log_deficit_formatted'] = $group['total_deficit_formatted'];

            // Uncapped original hours (includes time over 08:00/day) — PDF "All time" for full-access admins
            $group['all_time_formatted'] = \App\Support\DtrEmployeeAttendance::formatMinutesAsHours(
                \App\Support\DtrEmployeeAttendance::sumUncappedMinutesForRecords($group['records'] ?? [])
            );

            // Calculate balance overtime for this employee: Overtime - Deficit (from completed weeks only)
            // Negative balance means deficit exceeds overtime
            $employeeBalanceOvertimeHours = $employeeOvertimeFromCompletedWeeks - $employeeDeficitHours;
            $employeeBalanceOvertimeMinutes = (int) round(abs($employeeBalanceOvertimeHours) * 60);
            $employeeBalanceOvertimeH = intdiv($employeeBalanceOvertimeMinutes, 60);
            $employeeBalanceOvertimeM = $employeeBalanceOvertimeMinutes % 60;
            $group['balance_overtime_formatted'] = ($employeeBalanceOvertimeHours < 0 ? '-' : '') . sprintf('%02d:%02d', $employeeBalanceOvertimeH, $employeeBalanceOvertimeM);
            $group['is_balance_negative'] = $employeeBalanceOvertimeHours < 0;
        }

        // Recalculate overall totals to include leave/travel hours
        $totalHoursWithLeaves = $totalHours;
        $totalOvertimeWithLeaves = $totalOvertime;
        
        // Add hours from approved leave/travel records without DTR entries
        $employeeIds = $dtrs->pluck('user_id')->unique();
        foreach ($employeeIds as $employeeId) {
            // Add leave hours
            if (isset($leaveRequestMap[$employeeId])) {
                foreach ($leaveRequestMap[$employeeId] as $dateKey => $leave) {
                    if ($leave->status !== 'approved') {
                        continue;
                    }
                    
                    // Check if DTR exists
                    $hasDtr = isset($dtrMapByEmployeeAndDate[$employeeId][$dateKey]);
                    $dtrRecord = $hasDtr ? $dtrMapByEmployeeAndDate[$employeeId][$dateKey] : null;
                    
                    // Work From Home should only use actual imported DTR hours.
                    if ($leave->type === 'work_from_home') {
                        continue;
                    }

                    // Add if no DTR or DTR has 0 hours
                    if (!$hasDtr || ($dtrRecord && ($dtrRecord->total_hours ?? 0) == 0)) {
                        if ($dtrRecord && ($dtrRecord->total_hours ?? 0) > 0) {
                            $totalHoursWithLeaves += $dtrRecord->total_hours ?? 0;
                            $totalOvertimeWithLeaves += $dtrRecord->overtime_hours ?? 0;
                        } else {
                            $totalHoursWithLeaves += 8.0; // Default 8 hours for leave
                        }
                    }
                }
            }
            
            // Add travel hours
            if (isset($travelRequestMap[$employeeId])) {
                foreach ($travelRequestMap[$employeeId] as $dateKey => $travel) {
                    if ($travel->status !== 'approved') {
                        continue;
                    }
                    
                    // Check if DTR exists
                    $hasDtr = isset($dtrMapByEmployeeAndDate[$employeeId][$dateKey]);
                    $dtrRecord = $hasDtr ? $dtrMapByEmployeeAndDate[$employeeId][$dateKey] : null;
                    
                    // Add if no DTR or DTR has 0 hours
                    if (!$hasDtr || ($dtrRecord && ($dtrRecord->total_hours ?? 0) == 0)) {
                        if ($dtrRecord && ($dtrRecord->total_hours ?? 0) > 0) {
                            $totalHoursWithLeaves += $dtrRecord->total_hours ?? 0;
                            $totalOvertimeWithLeaves += $dtrRecord->overtime_hours ?? 0;
                        } else {
                            $totalHoursWithLeaves += 8.0; // Default 8 hours for travel
                        }
                    }
                }
            }
        }
        
        // Reformat totals with leave/travel hours included
        $totalMinutesWithLeaves = (int) round($totalHoursWithLeaves * 60);
        $totalHWithLeaves = intdiv($totalMinutesWithLeaves, 60);
        $totalMWithLeaves = $totalMinutesWithLeaves % 60;
        $totalHoursFormatted = sprintf('%02d:%02d', $totalHWithLeaves, $totalMWithLeaves);

        $totalOvertimeMinutesWithLeaves = (int) round($totalOvertimeWithLeaves * 60);
        $totalOvertimeHWithLeaves = intdiv($totalOvertimeMinutesWithLeaves, 60);
        $totalOvertimeMWithLeaves = $totalOvertimeMinutesWithLeaves % 60;
        $totalOvertimeFormatted = sprintf('%02d:%02d', $totalOvertimeHWithLeaves, $totalOvertimeMWithLeaves);

        $data = [
            'dtrs' => $dtrs,
            'groupedByEmployee' => $groupedByEmployee,
            'totalRecords' => $totalRecords,
            'totalHoursFormatted' => $totalHoursFormatted,
            'totalOvertimeFormatted' => $totalOvertimeFormatted,
            'totalDeficitFormatted' => $totalDeficitFormatted,
            'balanceOvertimeFormatted' => $balanceOvertimeFormatted,
            'isBalanceNegative' => $isBalanceNegative,
            'dateFrom' => $dateFrom ? Carbon::parse($dateFrom)->format('F d, Y') : 'All Time',
            'dateTo' => $dateTo ? Carbon::parse($dateTo)->format('F d, Y') : 'All Time',
            'selectedEmployee' => $selectedEmployee,
            'selectedDepartment' => $selectedDepartment,
            'leaveRequestMap' => $leaveRequestMap,
            'travelRequestMap' => $travelRequestMap,
            'dtrMapByEmployeeAndDate' => $dtrMapByEmployeeAndDate,
            'excludeWeekends' => $excludeWeekends,
            'showAllTime' => $user->isSuperAdmin(),
        ];

        $pdf = Pdf::loadView('admin.dtr.export-pdf', $data)->setPaper('a4', 'landscape');

        $filename = 'employee_dtr_export_' . ($dateFrom ? Carbon::parse($dateFrom)->format('Y-m-d') : 'all') . '_' . ($dateTo ? Carbon::parse($dateTo)->format('Y-m-d') : 'all') . '.pdf';
        return $pdf->stream($filename);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Dtr>  $dtrs
     * @return \Illuminate\Support\Collection<int, Dtr>
     */
    private function exportPdfExcludesWeekends(Request $request): bool
    {
        if ($request->has('exclude_weekends')) {
            return $request->boolean('exclude_weekends');
        }

        return true;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Dtr>  $dtrs
     * @return \Illuminate\Support\Collection<int, Dtr>
     */
    private function filterDtrCollectionByWeekendExportPolicy($dtrs, bool $excludeWeekends)
    {
        if (! $excludeWeekends) {
            return $dtrs;
        }

        return $dtrs->filter(function (Dtr $dtr) {
            return ! Carbon::parse($dtr->date)->isWeekend();
        })->values();
    }

    private function filterDtrCollectionToActiveUsers($dtrs)
    {
        return $dtrs->filter(function (Dtr $dtr) {
            return $dtr->user instanceof User && $dtr->user->is_active;
        })->values();
    }

    /**
     * Partial match on student name, email, ID, or school (university).
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    private function applyStudentUserSearch($query, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }

        $term = '%' . addcslashes($search, '%_\\') . '%';

        $query->where(function ($q) use ($term, $search) {
            if (ctype_digit($search)) {
                $q->orWhere('id', (int) $search);
            }

            $q->orWhere('name', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhereHas('university', function ($uq) use ($term) {
                    $uq->where(function ($inner) use ($term) {
                        $inner->where('name', 'like', $term)
                            ->orWhere('location', 'like', $term)
                            ->orWhere('code', 'like', $term);
                    });
                });
        });
    }

    private function formatDecimalHoursToHhMm(float $decimalHours): string
    {
        $minutes = max(0, (int) round($decimalHours * 60));

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function parseHhMmToDecimal(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $parts = explode(':', trim($value));
        if (count($parts) !== 2) {
            return null;
        }

        return ((int) $parts[0]) + ((int) $parts[1] / 60);
    }

    private function resolveOvertimeDecimal(Request $request, float $totalDecimal): float
    {
        if ($request->filled('overtime_hours')) {
            $manual = $this->parseHhMmToDecimal($request->overtime_hours);
            if ($manual !== null) {
                return max(0, $manual);
            }
        }

        $standardDecimal = 8.0;

        return $totalDecimal > $standardDecimal
            ? $totalDecimal - $standardDecimal
            : 0;
    }

    private function assertCanManageEmployeeDtrRecord(Dtr $dtr): void
    {
        $dtr->loadMissing('user');
        $this->assertCanManageEmployeeDtr($dtr->user);
    }

    private function assertCanManageEmployeeDtr(?User $employee): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        if (! $employee || ! $employee->isEmployeeDtrSubject()) {
            abort(404, 'Employee DTR record not found.');
        }

        if ($user->isAdmin()) {
            return;
        }

        if ($user->canAccessEmployeeManagement() || $user->canAccessEmployeeFeature('dtr')) {
            $allowedDepartmentIds = $user->getAllowedDepartmentIds();
            if ($allowedDepartmentIds !== null) {
                $normalized = array_map('intval', $allowedDepartmentIds);
                if (! in_array((int) $employee->department_id, $normalized, true)) {
                    abort(403, 'Access denied. You cannot manage this employee department.');
                }
            }

            return;
        }

        abort(403, 'Access denied. You do not have permission to manage employee DTR records.');
    }
}
