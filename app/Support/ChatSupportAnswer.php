<?php

namespace App\Support;

use App\Models\Dtr;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\UserActivity;
use Carbon\Carbon;

/**
 * Answers Live Support questions from the signed-in user's own records and activity.
 * Other accounts, credentials, IP addresses, and system error logs are never included.
 */
final class ChatSupportAnswer
{
    public static function reply(User $user, string $question): string
    {
        $question = trim($question);
        if ($question === '') {
            return self::fallback();
        }

        if (self::asksAboutAnotherAccount($user, $question)) {
            return 'I can only answer from the records of the account you are signed in with. I cannot look up another person\'s history.';
        }

        $topics = self::topics($question);
        if ($topics === []) {
            return self::fallback();
        }

        $sections = [];
        foreach ($topics as $topic) {
            $section = match ($topic) {
                'greeting' => self::greeting(),
                'leave_balance' => self::leaveBalance($user),
                'leave_history' => self::leaveHistory($user, $question),
                'overtime' => self::overtime($user),
                'attendance' => self::attendance($user),
                'training' => self::training($user),
                'activity' => self::activity($user, $question),
                default => null,
            };

            if (is_string($section) && $section !== '') {
                $sections[] = $section;
            }
        }

        $sections = array_values(array_unique($sections));
        if ($sections === []) {
            return self::fallback();
        }

        return implode("\n\n", $sections);
    }

    /**
     * @return list<string>
     */
    public static function topics(string $question): array
    {
        $text = mb_strtolower(trim($question));
        if ($text === '') {
            return [];
        }

        $topics = [];

        if (preg_match('/\b(hello|hi|hey|good morning|good afternoon|help)\b/u', $text) && ! self::hasRecordIntent($text)) {
            $topics[] = 'greeting';
        }

        if (self::mentions($text, ['leave credit', 'leave credits', 'leave balance', 'remaining leave', 'vacation balance', 'sick balance', 'how many leave', 'credits left'])) {
            $topics[] = 'leave_balance';
        }

        if (self::mentions($text, ['leave request', 'leave status', 'my leave', 'vacation', 'sick leave', 'pending leave', 'approved leave', 'rejected', 'resubmit', 'work from home', 'wfh', 'absent', 'offset', 'maternity', 'paternity', 'convert to cash'])) {
            $topics[] = 'leave_history';
        }

        if (self::mentions($text, ['overtime', 'ot balance', 'offset balance'])) {
            $topics[] = 'overtime';
        }

        if (self::mentions($text, ['dtr', 'attendance', 'time in', 'time out', 'clock in', 'clock out', 'timed in', 'present today', 'absent today'])) {
            $topics[] = 'attendance';
        }

        if (self::mentions($text, ['training hour', 'training hours', 'required hours', 'remaining hours', 'ojt hour', 'internship hour'])) {
            $topics[] = 'training';
        }

        if (self::mentions($text, ['activity', 'history', 'log', 'logs', 'last login', 'last log in', 'signed in', 'sign in', 'login history', 'what happened', 'recent action'])) {
            $topics[] = 'activity';
        }

        if ($topics === [] && self::mentions($text, ['my record', 'my records', 'my status', 'check my'])) {
            $topics = ['leave_history', 'attendance', 'activity'];
        }

        return array_values(array_unique($topics));
    }

    public static function asksAboutAnotherAccount(User $user, string $question): bool
    {
        if (! preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $question, $matches)) {
            return false;
        }

        $own = mb_strtolower((string) $user->email);
        foreach ($matches[0] as $email) {
            if (mb_strtolower($email) !== $own) {
                return true;
            }
        }

        return false;
    }

    private static function hasRecordIntent(string $text): bool
    {
        return self::mentions($text, ['leave', 'dtr', 'attendance', 'overtime', 'hour', 'login', 'activity', 'log', 'history', 'record', 'status']);
    }

    /**
     * @param  list<string>  $needles
     */
    private static function mentions(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function greeting(): string
    {
        return 'Hello. I can check your own leave credits, leave requests, overtime, attendance, training hours, and recent account activity. What would you like me to look up?';
    }

    private static function fallback(): string
    {
        return 'I can answer from your own records: leave credits, leave request status, overtime, attendance, training hours, and recent account activity. I could not match this question to those records. Your message is saved, and support staff can follow up.';
    }

    private static function leaveBalance(User $user): string
    {
        if (! $user->isStaffMember()) {
            return 'Leave credits apply to employee accounts. I can still check your leave request history if you ask about a request.';
        }

        $summary = StaffLeaveCredits::summaryForUser($user);
        $year = (int) $summary['year'];

        return sprintf(
            'Based on your %d leave credits: allowance %s, used %s, remaining %s, held by pending requests %s, available to file %s.',
            $year,
            self::days((float) $summary['allowance']),
            self::days((float) $summary['used']),
            self::days((float) $summary['remaining']),
            self::days((float) $summary['pending']),
            self::days((float) $summary['available'])
        );
    }

    private static function leaveHistory(User $user, string $question): string
    {
        $requests = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();
        if ($requests->isEmpty()) {
            return 'I checked your leave requests and found none that match this question.';
        }

        $lines = ['Based on your leave request history:'];
        foreach ($requests as $request) {
            $start = self::date($request->start_date);
            $end = $request->end_date ? self::date($request->end_date) : null;
            $range = $end && $end !== $start ? $start.' to '.$end : $start;
            $line = sprintf('- %s, %s, %s', $request->type_label, $range ?: 'no date', ucfirst((string) $request->status));
            if ($request->status === 'rejected' && filled($request->admin_notes)) {
                $line .= '. Review note: '.self::clip((string) $request->admin_notes, 180);
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    private static function overtime(User $user): string
    {
        if (! $user->isStaffMember() && ! $user->isStudent()) {
            return 'Overtime balance is available for employee and student accounts.';
        }

        $earnedMinutes = 0;
        $approved = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->where('type', 'overtime')
            ->where('status', 'approved')
            ->countedInOvertimeBalance(Carbon::today())
            ->get(['reason']);

        foreach ($approved as $request) {
            $raw = (string) ($request->reason ?? '');
            if (preg_match('/Total Overtime Hours:\s*([0-9]{2}:[0-9]{2})/', $raw, $match)) {
                [$hours, $minutes] = array_map('intval', explode(':', $match[1]));
                $earnedMinutes += ($hours * 60) + $minutes;
            }
        }

        $offsetHours = (float) LeaveRequest::query()
            ->where('user_id', $user->id)
            ->where('type', 'offset')
            ->where('status', 'approved')
            ->get()
            ->sum('offset_hours_needed');
        $pendingMinutes = (int) round(LeaveRequest::pendingOffsetHoursForUser((int) $user->id) * 60);
        $balance = $earnedMinutes - (int) round($offsetHours * 60) - $pendingMinutes;

        return sprintf(
            'Based on your overtime records: approved overtime %s, approved offset %s, held by pending offset %s, current balance %s.',
            self::hoursMinutes($earnedMinutes),
            self::hoursMinutes((int) round($offsetHours * 60)),
            self::hoursMinutes($pendingMinutes),
            self::hoursMinutes($balance)
        );
    }

    private static function attendance(User $user): string
    {
        $today = Dtr::query()
            ->where('user_id', $user->id)
            ->whereDate('date', Carbon::today())
            ->orderByDesc('id')
            ->first();

        $recent = Dtr::query()
            ->where('user_id', $user->id)
            ->orderByDesc('date')
            ->limit(3)
            ->get();

        if (! $today && $recent->isEmpty()) {
            return 'I checked your attendance records and found no DTR entries yet.';
        }

        $lines = ['Based on your attendance records:'];
        if ($today) {
            $lines[] = sprintf(
                '- Today (%s): %s, time in %s, time out %s, total hours %s.',
                self::date($today->date),
                $today->status ?: 'recorded',
                self::clock($today->time_in),
                self::clock($today->time_out),
                $today->total_hours !== null ? (string) $today->total_hours : 'not set'
            );
        } else {
            $lines[] = '- No DTR entry is recorded for today.';
        }

        foreach ($recent as $record) {
            if ($today && (int) $record->id === (int) $today->id) {
                continue;
            }
            $lines[] = sprintf(
                '- %s: %s, time in %s, time out %s.',
                self::date($record->date),
                $record->status ?: 'recorded',
                self::clock($record->time_in),
                self::clock($record->time_out)
            );
        }

        return implode("\n", $lines);
    }

    private static function training(User $user): string
    {
        if (! $user->isStudent()) {
            return 'Training hours apply to student accounts. I can check your attendance if you ask about DTR.';
        }

        $summary = StudentTrainingProgress::summary($user);

        return sprintf(
            'Based on your training records: required %s hours, logged %s hours, remaining %s hours.',
            self::hours((float) $summary['required']),
            self::hours((float) $summary['logged']),
            self::hours((float) $summary['remaining'])
        );
    }

    private static function activity(User $user, string $question = ''): string
    {
        $text = mb_strtolower($question);
        $loginQuestion = self::mentions($text, ['last login', 'last log in', 'signed in', 'sign in', 'login history']);

        $query = UserActivity::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if ($loginQuestion) {
            $query->whereIn('activity_type', ['login', 'logout']);
        } else {
            $query->where(function ($inner) {
                $inner->whereIn('activity_type', ['login', 'logout'])
                    ->orWhere(function ($page) {
                        $page->where('activity_type', '!=', 'page_view')
                            ->where('action', 'not like', '%unread-count%')
                            ->where('action', 'not like', '%status.update%');
                    });
            });
        }

        $activities = $query->limit($loginQuestion ? 3 : 5)->get();

        if ($activities->isEmpty() && ! $loginQuestion) {
            $activities = UserActivity::query()
                ->where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();
        }

        if ($activities->isEmpty()) {
            return $loginQuestion
                ? 'I checked your account activity and found no sign-in records.'
                : 'I checked your account activity and found no recent log entries.';
        }

        $lines = [$loginQuestion ? 'Based on your sign-in history:' : 'Based on your recent account activity:'];
        foreach ($activities as $activity) {
            $when = $activity->created_at
                ? $activity->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A')
                : 'unknown time';
            $lines[] = '- '.$when.': '.self::clip(self::activityLabel($activity), 140);
        }

        return implode("\n", $lines);
    }

    private static function activityLabel(UserActivity $activity): string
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

        return $summary;
    }

    private static function days(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $formatted.' '.($value == 1.0 ? 'day' : 'days');
    }

    private static function hours(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private static function hoursMinutes(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $absolute = abs($minutes);

        return sprintf('%s%02d:%02d', $sign, intdiv($absolute, 60), $absolute % 60);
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

        return $text !== '' ? $text : 'not recorded';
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
