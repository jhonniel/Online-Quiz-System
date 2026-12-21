<?php

namespace App\Support;

use App\Models\ChatMessage;
use App\Models\Dtr;
use App\Models\DtrDeficit;
use App\Models\DtrHoliday;
use App\Models\DtrTimeRequest;
use App\Models\EmployeeDocumentSignature;
use App\Models\EmployeeFileRequest;
use App\Models\EmployeePayslip;
use App\Models\Feedback;
use App\Models\File;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestLog;
use App\Models\Notification;
use App\Models\QuizAssignment;
use App\Models\QuizAttemptHistory;
use App\Models\SystemAnnouncement;
use App\Models\Task;
use App\Models\TicketReport;
use App\Models\User;
use App\Models\UserActivity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Searches records the signed-in user is allowed to see.
 * Other accounts, credentials, IP addresses, coordinates, and error logs are never returned.
 */
final class ChatSupportSearch
{
    /** @var list<string> */
    private const STOP_WORDS = [
        'the', 'and', 'for', 'are', 'was', 'were', 'you', 'your', 'yours', 'have', 'has', 'had',
        'did', 'does', 'can', 'could', 'would', 'should', 'please', 'what', 'when', 'where',
        'who', 'whom', 'why', 'how', 'about', 'with', 'from', 'this', 'that', 'these', 'those',
        'there', 'here', 'just', 'also', 'still', 'been', 'being', 'into', 'onto', 'than',
        'then', 'them', 'they', 'their', 'will', 'shall', 'may', 'might', 'must', 'need',
        'want', 'know', 'tell', 'show', 'give', 'check', 'find', 'search', 'look', 'looking',
        'asked', 'ask', 'any', 'all', 'not', 'but', 'out', 'our', 'its', 'his', 'her',
        'she', 'him', 'himself', 'herself', 'myself', 'yourself', 'today', 'yesterday',
        'tomorrow', 'week', 'month', 'year', 'hello', 'thanks', 'thank', 'please',
        'support', 'question', 'questions', 'record', 'records', 'information', 'details',
        'account', 'confirm', 'really', 'very', 'some', 'something', 'anything',
    ];

    /**
     * @return list<string>
     */
    public static function terms(string $question): array
    {
        $text = mb_strtolower(trim($question));
        $text = preg_replace('/[^\p{L}\p{N}\s\-\/]/u', ' ', $text) ?? $text;
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $terms = [];

        foreach ($parts as $part) {
            $part = trim($part, '-/');
            if ($part === '' || mb_strlen($part) < 3 || in_array($part, self::STOP_WORDS, true)) {
                continue;
            }
            if (preg_match('/^\d{1,2}$/', $part)) {
                continue;
            }
            $terms[] = $part;
        }

        return array_values(array_unique($terms));
    }

    public static function isFollowUp(string $question): bool
    {
        $text = mb_strtolower(trim($question));
        if ($text === '') {
            return false;
        }

        if (preg_match('/^(and|also|what about|how about|same for|the latest|the last one|that one|the pending one|yesterday|today)\b/u', $text)) {
            return true;
        }

        $words = preg_split('/\s+/', $text) ?: [];

        return count($words) <= 4 && ! self::mentionsLookupSubject($text);
    }

    public static function asksForSecret(string $question): bool
    {
        $text = mb_strtolower($question);
        if (! preg_match('/\b(password|passcode|totp|otp secret|recovery codes?|api key|access token|remember token|p12 password|certificate password)\b/u', $text)) {
            return false;
        }

        return ! preg_match('/\b(forgot|reset|change|update|how do i|how to|cannot|can\'t|unable)\b/u', $text);
    }

    public static function asksAboutOtherPeople(string $question): bool
    {
        $text = mb_strtolower($question);

        return (bool) preg_match('/\b(all users|every employee|every user|another employee|another person|someone else|other people\'?s|other employees|list of users|list all users)\b/u', $text);
    }

    public static function mentionedStatus(string $question): ?string
    {
        $text = mb_strtolower($question);
        foreach (['pending', 'approved', 'rejected', 'fulfilled', 'open', 'closed', 'late', 'present', 'absent'] as $status) {
            if (preg_match('/\b'.preg_quote($status, '/').'\b/u', $text)) {
                return $status;
            }
        }

        return null;
    }

    public static function mentionedDate(string $question): ?Carbon
    {
        $text = mb_strtolower($question);
        $today = Carbon::today();
        $relative = null;
        $relativeAt = -1;
        foreach (['yesterday' => -1, 'today' => 0, 'tomorrow' => 1] as $word => $offset) {
            $at = mb_strrpos($text, $word);
            if ($at !== false && $at >= $relativeAt) {
                $relative = $today->copy()->addDays($offset);
                $relativeAt = $at;
            }
        }
        if ($relative !== null) {
            return $relative;
        }
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $question, $match)) {
            return Carbon::parse($match[1])->startOfDay();
        }

        $months = 'january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec';
        if (preg_match('/\b('.$months.')\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s*(\d{4}))?\b/u', $text, $match)) {
            $year = $match[3] ?? (string) $today->year;

            return Carbon::parse($match[1].' '.$match[2].' '.$year)->startOfDay();
        }

        return null;
    }

    /**
     * @return array{
     *     terms: list<string>,
     *     status: ?string,
     *     date: ?string,
     *     areas: list<string>,
     *     hits: list<array{area: string, sentence: string, score: int}>
     * }
     */
    public static function search(User $user, string $question): array
    {
        $terms = self::terms($question);
        $status = self::mentionedStatus($question);
        $date = self::mentionedDate($question);
        $areas = [
            'account',
            'leave requests',
            'attendance',
            'time requests',
            'payslips',
            'documents',
            'notifications',
            'quizzes',
            'files',
            'feedback',
            'tasks',
            'support tickets',
            'announcements',
            'holidays',
            'recent activity',
            'this chat',
        ];

        if (! $user->id) {
            return [
                'terms' => $terms,
                'status' => $status,
                'date' => $date?->toDateString(),
                'areas' => $areas,
                'hits' => [],
            ];
        }

        $hits = [];
        foreach (self::collectors($user, $question) as $area => $collector) {
            try {
                foreach ($collector() as $hit) {
                    $hits[] = $hit;
                }
            } catch (\Throwable) {
                // Keep answering from the other records when one table cannot be read.
            }
        }

        $lowerQuestion = mb_strtolower($question);
        $asksAboutChat = (bool) preg_match('/\b(chat|asked|earlier|previous|conversation|said)\b/u', $lowerQuestion);
        $asksAboutActivity = (bool) preg_match('/\b(activity|history|login|log in|signed in|opened|visited|page|pages|log|logs)\b/u', $lowerQuestion);
        $hits = array_values(array_filter($hits, function (array $hit) use ($terms, $status, $date, $question, $asksAboutChat, $asksAboutActivity) {
            if (($hit['area'] ?? '') === 'chat' && ! $asksAboutChat) {
                return false;
            }
            if (($hit['area'] ?? '') === 'activity' && ! $asksAboutActivity) {
                return false;
            }

            return self::scoreHit($hit, $terms, $status, $date, $question) > 0;
        }));

        $asksAboutChat = (bool) preg_match('/\b(chat|asked|earlier|previous|conversation|said)\b/u', mb_strtolower($question));
        usort($hits, function (array $left, array $right) use ($terms, $status, $date, $question, $asksAboutChat) {
            $leftScore = self::scoreHit($left, $terms, $status, $date, $question);
            $rightScore = self::scoreHit($right, $terms, $status, $date, $question);
            if ($asksAboutChat) {
                $leftScore += (($left['area'] ?? '') === 'chat') ? 8 : 0;
                $rightScore += (($right['area'] ?? '') === 'chat') ? 8 : 0;
            }

            return $rightScore <=> $leftScore;
        });

        $hits = array_slice($hits, 0, 6);
        foreach ($hits as $index => $hit) {
            $hits[$index]['score'] = self::scoreHit($hit, $terms, $status, $date, $question);
        }

        return [
            'terms' => $terms,
            'status' => $status,
            'date' => $date?->toDateString(),
            'areas' => $areas,
            'hits' => $hits,
        ];
    }

    /**
     * @return array<string, callable(): list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>>
     */
    private static function collectors(User $user, string $question): array
    {
        return [
            'account' => fn () => self::accountHits($user),
            'leave' => fn () => self::leaveHits($user),
            'leave_logs' => fn () => self::leaveLogHits($user),
            'attendance' => fn () => self::attendanceHits($user),
            'time_requests' => fn () => self::timeRequestHits($user),
            'deficits' => fn () => self::deficitHits($user),
            'payslips' => fn () => self::payslipHits($user, $question),
            'documents' => fn () => self::documentHits($user),
            'signatures' => fn () => self::signatureHits($user),
            'notifications' => fn () => self::notificationHits($user),
            'quizzes' => fn () => self::quizHits($user),
            'files' => fn () => self::fileHits($user),
            'feedback' => fn () => self::feedbackHits($user),
            'tasks' => fn () => self::taskHits($user),
            'tickets' => fn () => self::ticketHits($user),
            'announcements' => fn () => self::announcementHits(),
            'holidays' => fn () => self::holidayHits(),
            'activity' => fn () => self::activityHits($user, $question),
            'chat' => fn () => self::chatHits($user, $question),
        ];
    }

    /**
     * @param  array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}  $hit
     * @param  list<string>  $terms
     */
    private static function scoreHit(array $hit, array $terms, ?string $status, ?Carbon $date, string $question): int
    {
        $haystack = mb_strtolower($hit['haystack'].' '.$hit['sentence'].' '.$hit['area']);
        $score = 0;
        $matchedTerms = 0;

        foreach ($terms as $term) {
            $variants = [$term, str_replace(' ', '_', $term)];
            if (str_ends_with($term, 's') && mb_strlen($term) > 3) {
                $variants[] = mb_substr($term, 0, -1);
            }
            foreach ($variants as $variant) {
                if ($variant !== '' && str_contains($haystack, $variant)) {
                    $score += 3;
                    $matchedTerms++;
                    break;
                }
            }
        }

        $asksBroadly = self::asksBroadly($question);
        if ($terms !== [] && $matchedTerms === 0 && ! $asksBroadly) {
            return 0;
        }

        if ($status !== null) {
            if (($hit['status'] ?? null) === $status || str_contains($haystack, $status)) {
                $score += 4;
            } elseif (($hit['status'] ?? null) !== null) {
                return 0;
            }
        }

        if ($date !== null && ! empty($hit['date'])) {
            if ($hit['date'] === $date->toDateString()) {
                $score += 5;
            } elseif (self::dateFiltersArea($hit['area'], $question)) {
                return 0;
            }
        }

        if ($score === 0 && $asksBroadly) {
            return 1;
        }

        if ($score === 0 && $terms === [] && ($status !== null || $date !== null) && ($hit['status'] !== null || $hit['date'] !== null)) {
            return 2;
        }

        return $score;
    }

    private static function asksBroadly(string $question): bool
    {
        $text = mb_strtolower($question);
        if (! preg_match('/\b(my records|my status|check my|what do you know|look up my|search my|anything pending|any pending)\b/u', $text)) {
            return false;
        }

        $specific = array_values(array_diff(self::terms($question), ['pending', 'status', 'records']));

        return $specific === [];
    }

    private static function dateFiltersArea(string $area, string $question): bool
    {
        $text = mb_strtolower($question);
        if (! preg_match('/\b(leave|dtr|attendance|time in|time out|present|absent|late|holiday|overtime)\b/u', $text)) {
            return false;
        }

        return in_array($area, ['leave', 'attendance', 'time request', 'holiday'], true);
    }

    private static function mentionsLookupSubject(string $text): bool
    {
        return (bool) preg_match('/\b(leave|dtr|attendance|overtime|payslip|salary|name|email|department|quiz|file|document|notification|holiday|login|password|printer)\b/u', $text);
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function accountHits(User $user): array
    {
        $user->loadMissing(['department', 'departmentPosition']);
        $department = trim((string) ($user->department->name ?? ''));
        $position = trim((string) ($user->payslipPositionLabel() ?? ''));
        $role = (string) $user->role;
        $sentence = 'You are signed in as '.$user->name.'. This account uses '.$user->email.' and the role is '.$role.'.';
        if ($department !== '') {
            $sentence .= ' The department on file is '.$department.'.';
        }
        if ($position !== '') {
            $sentence .= ' The position on file is '.$position.'.';
        }
        if ($user->date_hired) {
            $sentence .= ' The hire date on file is '.self::date($user->date_hired).'.';
        }

        return [[
            'area' => 'account',
            'sentence' => $sentence,
            'haystack' => mb_strtolower($user->name.' '.$user->email.' '.$role.' '.$department.' '.$position.' name email role department position hired account'),
            'status' => null,
            'date' => null,
        ]];
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function leaveHits(User $user): array
    {
        if (! Schema::hasTable('leave_requests')) {
            return [];
        }

        $hits = [];
        $requests = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->orderByDesc('start_date')
            ->limit(40)
            ->get();

        foreach ($requests as $request) {
            $label = $request->type_label;
            $start = self::date($request->start_date);
            $end = $request->end_date ? self::date($request->end_date) : null;
            $range = $end && $end !== $start ? $start.' to '.$end : ($start ?: 'no date');
            $sentence = 'Your '.$label.' for '.$range.' is '.$request->status.'.';
            if (filled($request->reason)) {
                $sentence .= ' Reason: '.self::clip((string) $request->reason, 140).'.';
            }
            if ($request->status === 'rejected' && filled($request->admin_notes)) {
                $sentence .= ' Review note: '.self::clip((string) $request->admin_notes, 140).'.';
            }

            $hits[] = [
                'area' => 'leave',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($label.' '.$request->type.' '.$request->status.' '.$request->reason.' '.$request->admin_notes.' leave request'),
                'status' => (string) $request->status,
                'date' => $request->start_date ? Carbon::parse($request->start_date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function leaveLogHits(User $user): array
    {
        if (! Schema::hasTable('leave_request_logs') || ! Schema::hasTable('leave_requests')) {
            return [];
        }

        $hits = [];
        $logs = LeaveRequestLog::query()
            ->whereHas('leaveRequest', fn (Builder $query) => $query->where('user_id', $user->id))
            ->with('leaveRequest:id,user_id,type,start_date,status')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        foreach ($logs as $log) {
            $request = $log->leaveRequest;
            if (! $request) {
                continue;
            }
            $label = LeaveRequest::labelForType($request->type);
            $sentence = 'The latest recorded action on your '.$label.' is '.$log->action;
            if ($log->status_after) {
                $sentence .= ', and the status became '.$log->status_after;
            }
            $sentence .= '.';
            if (filled($log->notes)) {
                $sentence .= ' Note: '.self::clip((string) $log->notes, 140).'.';
            }

            $hits[] = [
                'area' => 'leave',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($label.' '.$log->action.' '.$log->status_after.' '.$log->notes.' leave history'),
                'status' => $log->status_after ? (string) $log->status_after : (string) $request->status,
                'date' => $request->start_date ? Carbon::parse($request->start_date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function attendanceHits(User $user): array
    {
        if (! Schema::hasTable('dtrs')) {
            return [];
        }

        $hits = [];
        foreach (Dtr::query()->where('user_id', $user->id)->orderByDesc('date')->limit(40)->get() as $record) {
            $date = self::date($record->date);
            $sentence = 'Your DTR for '.$date.' is '.($record->status ?: 'recorded').', with time in '.self::clock($record->time_in).' and time out '.self::clock($record->time_out).'.';
            if ($record->total_hours !== null) {
                $sentence .= ' Total hours: '.$record->total_hours.'.';
            }
            if (filled($record->remarks)) {
                $sentence .= ' Remarks: '.self::clip((string) $record->remarks, 120).'.';
            }

            $hits[] = [
                'area' => 'attendance',
                'sentence' => $sentence,
                'haystack' => mb_strtolower(($record->status ?: '').' '.$record->remarks.' dtr attendance time in time out '.$date),
                'status' => $record->status ? (string) $record->status : null,
                'date' => $record->date ? Carbon::parse($record->date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function timeRequestHits(User $user): array
    {
        if (! Schema::hasTable('dtr_time_requests')) {
            return [];
        }

        $hits = [];
        foreach (DtrTimeRequest::query()->where('user_id', $user->id)->orderByDesc('date')->limit(20)->get() as $request) {
            $kind = $request->isOvertime() ? 'overtime request' : 'time request';
            $sentence = 'Your '.$kind.' for '.self::date($request->date).' is '.$request->status.'.';
            if ($request->hours !== null) {
                $sentence .= ' Hours: '.$request->hours.'.';
            }
            if (filled($request->remarks)) {
                $sentence .= ' Remarks: '.self::clip((string) $request->remarks, 120).'.';
            }

            $hits[] = [
                'area' => 'time request',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($kind.' '.$request->status.' '.$request->remarks.' overtime additional time'),
                'status' => (string) $request->status,
                'date' => $request->date ? Carbon::parse($request->date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function deficitHits(User $user): array
    {
        if (! Schema::hasTable('dtr_deficits')) {
            return [];
        }

        $hits = [];
        foreach (DtrDeficit::query()->where('user_id', $user->id)->orderByDesc('week_start_date')->limit(8)->get() as $deficit) {
            $sentence = 'Your DTR deficit for '.self::date($deficit->week_start_date).' to '.self::date($deficit->week_end_date).' is '.$deficit->deficit_hours.' hours';
            $sentence .= $deficit->is_applied ? ', and it has been applied.' : ', and it has not been applied yet.';

            $hits[] = [
                'area' => 'attendance',
                'sentence' => $sentence,
                'haystack' => mb_strtolower('dtr deficit undertime hours '.$deficit->deficit_hours),
                'status' => $deficit->is_applied ? 'approved' : 'pending',
                'date' => $deficit->week_start_date ? Carbon::parse($deficit->week_start_date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function payslipHits(User $user, string $question): array
    {
        if (! $user->isStaffMember() || ! Schema::hasTable('employee_payslips')) {
            return [];
        }

        $asksAmount = (bool) preg_match('/\b(how much|amount|net pay|gross|salary|take home|take-home)\b/u', mb_strtolower($question));
        $hits = [];
        foreach (EmployeePayslip::query()->where('user_id', $user->id)->orderByDesc('period_start')->limit(12)->get() as $payslip) {
            $period = $payslip->period_start && $payslip->period_end
                ? self::date($payslip->period_start).' to '.self::date($payslip->period_end)
                : 'a released period';
            $sentence = 'You have a payslip for '.$period.'.';
            $sentence .= $payslip->signed_at ? ' It has been signed.' : ' It is not signed yet.';
            if ($asksAmount && $payslip->net_pay !== null) {
                $sentence .= ' Net pay on that payslip is '.$payslip->net_pay.'.';
            }

            $hits[] = [
                'area' => 'payslip',
                'sentence' => $sentence,
                'haystack' => mb_strtolower('payslip salary pay '.$period.' '.($payslip->position ?? '')),
                'status' => $payslip->signed_at ? 'approved' : 'pending',
                'date' => $payslip->period_start ? Carbon::parse($payslip->period_start)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function documentHits(User $user): array
    {
        if (! Schema::hasTable('employee_file_requests')) {
            return [];
        }

        $hits = [];
        foreach (EmployeeFileRequest::query()->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get() as $request) {
            $title = $request->title ?: ($request->request_type ?: 'Document request');
            $sentence = 'Your document request "'.$title.'" is '.$request->status.'.';
            if (filled($request->admin_notes)) {
                $sentence .= ' Note: '.self::clip((string) $request->admin_notes, 120).'.';
            }

            $hits[] = [
                'area' => 'document',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($title.' '.$request->request_type.' '.$request->status.' '.$request->employee_notes.' document certificate'),
                'status' => (string) $request->status,
                'date' => optional($request->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function signatureHits(User $user): array
    {
        if (! Schema::hasTable('employee_document_signatures')) {
            return [];
        }

        $hits = [];
        foreach (EmployeeDocumentSignature::query()->where('user_id', $user->id)->orderByDesc('id')->limit(12)->get() as $signature) {
            $type = str_replace('_', ' ', (string) $signature->document_type);
            $sentence = $signature->isSigned()
                ? 'Your '.$type.' document is signed'.($signature->signed_at ? ' as of '.self::date($signature->signed_at) : '').'.'
                : 'Your '.$type.' document is not signed yet.';

            $hits[] = [
                'area' => 'document',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($type.' document signature nda handbook policy agreement contract'),
                'status' => $signature->isSigned() ? 'approved' : 'pending',
                'date' => optional($signature->signed_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function notificationHits(User $user): array
    {
        if (! Schema::hasTable('notifications')) {
            return [];
        }

        $hits = [];
        foreach (Notification::query()->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get() as $notification) {
            $state = $notification->is_read ? 'already read' : 'unread';
            $article = $notification->is_read ? 'an' : 'an';
            $sentence = 'You have '.$article.' '.$state.' notification, '.$notification->title.'.';
            if (filled($notification->message)) {
                $sentence .= ' '.self::clip(strip_tags((string) $notification->message), 140);
            }

            $hits[] = [
                'area' => 'notification',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($notification->title.' '.$notification->message.' '.$notification->type.' notification '.$state),
                'status' => $notification->is_read ? 'closed' : 'open',
                'date' => optional($notification->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function quizHits(User $user): array
    {
        $hits = [];
        if (Schema::hasTable('quiz_assignments')) {
            $assignments = QuizAssignment::query()
                ->with('quiz:id,title,topic')
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(15)
                ->get();

            foreach ($assignments as $assignment) {
                $title = $assignment->quiz->title ?? 'Assigned quiz';
                $state = $assignment->is_completed ? 'completed' : ($assignment->status ?: 'assigned');
                $sentence = 'Your quiz "'.$title.'" is '.$state.'.';
                if ($assignment->best_score !== null) {
                    $sentence .= ' Best score: '.$assignment->best_score.'.';
                }

                $hits[] = [
                    'area' => 'quiz',
                    'sentence' => $sentence,
                    'haystack' => mb_strtolower($title.' '.($assignment->quiz->topic ?? '').' quiz exam '.$state),
                    'status' => $assignment->is_completed ? 'approved' : 'pending',
                    'date' => optional($assignment->due_date)?->toDateString(),
                ];
            }
        }

        if (Schema::hasTable('quiz_attempt_history')) {
            foreach (QuizAttemptHistory::query()->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get() as $attempt) {
                $sentence = 'A quiz attempt on your account scored '.$attempt->score.' out of '.$attempt->total_questions.'.';
                $hits[] = [
                    'area' => 'quiz',
                    'sentence' => $sentence,
                    'haystack' => mb_strtolower('quiz attempt score '.$attempt->score.' '.$attempt->status),
                    'status' => $attempt->status ? (string) $attempt->status : null,
                    'date' => optional($attempt->completed_at)?->toDateString(),
                ];
            }
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function fileHits(User $user): array
    {
        if (! Schema::hasTable('files')) {
            return [];
        }

        $hits = [];
        $files = File::query()
            ->where('uploaded_by', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'name', 'original_name', 'description', 'updated_at']);

        foreach ($files as $file) {
            $name = $file->original_name ?: $file->name;
            $sentence = 'You have a file named "'.$name.'" in File Storage.';
            if (filled($file->description)) {
                $sentence .= ' '.self::clip((string) $file->description, 120);
            }

            $hits[] = [
                'area' => 'file',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($name.' '.$file->description.' file upload storage'),
                'status' => null,
                'date' => optional($file->updated_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function feedbackHits(User $user): array
    {
        if (! Schema::hasTable('feedbacks')) {
            return [];
        }

        $hits = [];
        foreach (Feedback::query()->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get() as $feedback) {
            $sentence = 'Your feedback "'.$feedback->title.'" is '.$feedback->status.'.';
            if (filled($feedback->admin_response)) {
                $sentence .= ' Reply: '.self::clip(strip_tags((string) $feedback->admin_response), 140);
            }

            $hits[] = [
                'area' => 'feedback',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($feedback->title.' '.$feedback->description.' '.$feedback->status.' '.$feedback->admin_response.' feedback'),
                'status' => (string) $feedback->status,
                'date' => optional($feedback->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function taskHits(User $user): array
    {
        if (! Schema::hasTable('tasks') || ! Schema::hasTable('task_assignments')) {
            return [];
        }

        $hits = [];
        $tasks = Task::query()
            ->whereHas('assignments', fn (Builder $query) => $query->where('user_id', $user->id))
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        foreach ($tasks as $task) {
            $sentence = 'Your task "'.$task->title.'" is '.$task->status.'.';
            if ($task->due_date) {
                $sentence .= ' Due '.self::date($task->due_date).'.';
            }

            $hits[] = [
                'area' => 'task',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($task->title.' '.$task->description.' '.$task->status.' task'),
                'status' => (string) $task->status,
                'date' => optional($task->due_date)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function ticketHits(User $user): array
    {
        if (! Schema::hasTable('ticket_reports') || ! filled($user->email)) {
            return [];
        }

        $hits = [];
        $tickets = TicketReport::query()
            ->where('email', $user->email)
            ->orderByDesc('id')
            ->limit(10)
            ->get(['ticket_number', 'type', 'description', 'status', 'created_at']);

        foreach ($tickets as $ticket) {
            $sentence = 'Your report '.$ticket->ticket_number.' is '.$ticket->status.'.';
            if (filled($ticket->description)) {
                $sentence .= ' '.self::clip((string) $ticket->description, 120);
            }

            $hits[] = [
                'area' => 'ticket',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($ticket->ticket_number.' '.$ticket->type.' '.$ticket->description.' '.$ticket->status.' ticket report'),
                'status' => (string) $ticket->status,
                'date' => optional($ticket->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function announcementHits(): array
    {
        if (! Schema::hasTable('system_announcements')) {
            return [];
        }

        $hits = [];
        $query = SystemAnnouncement::query()->orderByDesc('id')->limit(8);
        if (Schema::hasColumn('system_announcements', 'is_published')) {
            $query->where('is_published', true);
        }

        foreach ($query->get() as $announcement) {
            $sentence = 'A published announcement says "'.$announcement->title.'".';
            if (filled($announcement->content)) {
                $sentence .= ' '.self::clip(trim(strip_tags((string) $announcement->content)), 140);
            }

            $hits[] = [
                'area' => 'announcement',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($announcement->title.' '.$announcement->content.' announcement'),
                'status' => null,
                'date' => optional($announcement->published_at ?? $announcement->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function holidayHits(): array
    {
        if (! Schema::hasTable('dtr_holidays')) {
            return [];
        }

        $hits = [];
        foreach (DtrHoliday::query()->orderByDesc('date')->limit(20)->get() as $holiday) {
            $sentence = self::date($holiday->date).' is '.$holiday->name.' ('.str_replace('_', ' ', (string) $holiday->type).').';
            $hits[] = [
                'area' => 'holiday',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($holiday->name.' '.$holiday->type.' '.$holiday->notes.' holiday'),
                'status' => null,
                'date' => $holiday->date ? Carbon::parse($holiday->date)->toDateString() : null,
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function activityHits(User $user, string $question): array
    {
        if (! Schema::hasTable('user_activities')) {
            return [];
        }

        $terms = self::terms($question);
        $query = UserActivity::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if ($terms !== []) {
            $query->where(function (Builder $inner) use ($terms) {
                foreach (array_slice($terms, 0, 4) as $term) {
                    $like = '%'.$term.'%';
                    $inner->orWhere('action', 'like', $like)
                        ->orWhere('activity_type', 'like', $like)
                        ->orWhere('page_url', 'like', $like);
                }
            });
        } else {
            $query->where(function (Builder $inner) {
                $inner->whereIn('activity_type', ['login', 'logout'])
                    ->orWhere('activity_type', '!=', 'page_view');
            });
        }

        $hits = [];
        foreach ($query->limit(12)->get() as $activity) {
            $when = $activity->created_at
                ? $activity->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A')
                : 'an unknown time';
            $label = self::safeActivityLabel($activity, $user);
            $sentence = 'On '.$when.', your account recorded: '.$label.'.';

            $hits[] = [
                'area' => 'activity',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($label.' '.$activity->action.' '.$activity->activity_type.' login activity history'),
                'status' => null,
                'date' => optional($activity->created_at)?->timezone(config('app.timezone'))->toDateString(),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{area: string, sentence: string, haystack: string, status: ?string, date: ?string}>
     */
    private static function chatHits(User $user, string $question): array
    {
        if (! Schema::hasTable('chat_messages')) {
            return [];
        }

        $hits = [];
        $messages = ChatMessage::query()
            ->where('user_id', $user->id)
            ->where('message', '!=', $question)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['sender_type', 'admin_id', 'message', 'created_at']);

        foreach ($messages as $message) {
            $who = $message->sender_type === 'user'
                ? 'You asked'
                : (($message->admin_id === null) ? 'AI Support answered' : 'Live Support answered');
            $sentence = $who.': '.self::clip((string) $message->message, 160);

            $hits[] = [
                'area' => 'chat',
                'sentence' => $sentence,
                'haystack' => mb_strtolower($message->message.' chat support'),
                'status' => null,
                'date' => optional($message->created_at)?->toDateString(),
            ];
        }

        return $hits;
    }

    private static function safeActivityLabel(UserActivity $activity, User $user): string
    {
        if ($activity->activity_type === 'login' || $activity->action === 'user_login') {
            return 'Signed in';
        }
        if ($activity->activity_type === 'logout' || $activity->action === 'user_logout') {
            return 'Signed out';
        }

        $summary = trim($activity->displaySummary());
        if ($summary === '') {
            $summary = trim((string) ($activity->action ?: $activity->activity_type ?: 'Activity'));
        }

        $own = mb_strtolower((string) $user->email);
        $summary = preg_replace_callback('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', function (array $match) use ($own) {
            return mb_strtolower($match[0]) === $own ? $match[0] : 'another account';
        }, $summary) ?? $summary;

        if (str_contains($summary, '.')) {
            $summary = str_replace(['.', '_', '-'], ' ', $summary);
        }

        return self::clip($summary, 140);
    }

    private static function date(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->timezone(config('app.timezone'))->format('M j, Y');
    }

    private static function clock(mixed $value): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return 'not recorded';
        }

        try {
            return Carbon::parse($text)->format('g:i A');
        } catch (\Throwable) {
            return $text;
        }
    }

    private static function clip(string $value, int $limit): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        if (mb_strlen($value) <= $limit) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $limit - 1)).'…';
    }
}
