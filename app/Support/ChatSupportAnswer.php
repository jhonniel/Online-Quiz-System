<?php

namespace App\Support;

use App\Models\Dtr;
use App\Models\EmployeePayslip;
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
    /**
     * @param  list<array{sender?: string, message?: string}>  $history
     */
    public static function reply(User $user, string $question, array $history = []): string
    {
        $question = trim($question);
        if ($question === '') {
            return self::greeting($user);
        }

        if (ChatSupportSearch::asksAboutOtherPeople($question) || self::asksAboutAnotherAccount($user, $question)) {
            return 'I can only answer from the records of the account you are signed in with. I cannot look up another person\'s history.';
        }

        if (ChatSupportSearch::asksForSecret($question)) {
            return 'I cannot see or send passwords, security codes, or access keys. If you need to get back in, use Forgot password on the login page, or open your profile if you are already signed in.';
        }

        $resolved = self::resolveQuestion($question, $history);

        if (self::isIdentityQuestion($resolved) && ! self::asksAboutEarlierChat($resolved)) {
            return self::identity($user);
        }

        if (self::isInstructionQuestion($resolved)) {
            $guide = self::specificGuide($user, $resolved);
            if (is_string($guide) && $guide !== '') {
                return $guide;
            }
        }

        if (self::wantsDatabaseSearch($resolved)) {
            $search = $user->id ? ChatSupportSearch::search($user, $resolved) : ['hits' => [], 'terms' => [], 'areas' => []];
            if (($search['hits'] ?? []) !== []) {
                return self::speakHits($user, $question, $search['hits']);
            }

            return self::searchedFallback($user, $question, $search);
        }

        $topics = self::topics($resolved);
        $sections = [];
        foreach ($topics as $topic) {
            $section = match ($topic) {
                'greeting' => self::greeting($user),
                'identity' => self::identity($user),
                'leave_balance' => self::leaveBalance($user),
                'leave_history' => self::leaveHistory($user, $resolved),
                'overtime' => self::overtime($user),
                'attendance' => self::attendance($user, $resolved),
                'training' => self::training($user),
                'payslip' => self::payslips($user, $resolved),
                'activity' => self::activity($user, $resolved),
                default => null,
            };

            if (is_string($section) && $section !== '') {
                $sections[] = $section;
            }
        }

        $search = $user->id ? ChatSupportSearch::search($user, $resolved) : ['hits' => [], 'terms' => [], 'areas' => []];
        $extraHits = self::usefulHits($search['hits'] ?? [], $topics);

        if ($sections === [] && $extraHits !== []) {
            return self::speakHits($user, $question, $extraHits);
        }

        if ($sections !== []) {
            $strongHits = array_values(array_filter($extraHits, fn (array $hit) => (int) ($hit['score'] ?? 0) >= 6));
            if ($strongHits !== [] && self::wantsLookup($resolved)) {
                $sections[] = self::speakHits($user, $question, $strongHits, true);
            }

            $guide = self::specificGuide($user, $resolved);
            if (is_string($guide) && $guide !== '' && self::isInstructionQuestion($resolved)) {
                $sections[] = $guide;
            }

            return implode("\n\n", array_values(array_unique($sections)));
        }

        $guide = self::specificGuide($user, $resolved);
        if (is_string($guide) && $guide !== '') {
            return $guide;
        }

        return self::searchedFallback($user, $question, $search);
    }

    /**
     * @param  list<array{sender?: string, message?: string}>  $history
     */
    public static function resolveQuestion(string $question, array $history = []): string
    {
        $question = trim($question);
        if ($question === '' || ! ChatSupportSearch::isFollowUp($question)) {
            return $question;
        }

        for ($index = count($history) - 1; $index >= 0; $index--) {
            $sender = (string) ($history[$index]['sender'] ?? '');
            $previous = trim((string) ($history[$index]['message'] ?? ''));
            if ($sender === 'user' && $previous !== '' && strcasecmp($previous, $question) !== 0) {
                return $previous.' '.$question;
            }
        }

        return $question;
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

        if (self::isIdentityQuestion($text)) {
            $topics[] = 'identity';
        }

        if (self::mentions($text, ['leave credit', 'leave credits', 'leave balance', 'remaining leave', 'vacation balance', 'sick balance', 'how many leave', 'credits left'])) {
            $topics[] = 'leave_balance';
        }

        if (self::mentions($text, ['leave request', 'leave status', 'my leave', 'vacation', 'sick leave', 'pending leave', 'approved leave', 'rejected', 'resubmit', 'work from home', 'wfh', 'absent', 'offset', 'maternity', 'paternity', 'convert to cash'])
            || (! in_array('leave_balance', $topics, true) && preg_match('/\bleaves?\b/u', $text))) {
            $topics[] = 'leave_history';
        }

        if (self::mentions($text, ['overtime', 'ot balance', 'offset balance'])) {
            $topics[] = 'overtime';
        }

        if (self::mentions($text, ['dtr', 'attendance', 'time in', 'time out', 'clock in', 'clock out', 'timed in', 'present today', 'absent today', 'time record', 'late today', 'was i late'])) {
            $topics[] = 'attendance';
        }

        if (self::mentions($text, ['training hour', 'training hours', 'required hours', 'remaining hours', 'ojt hour', 'internship hour'])) {
            $topics[] = 'training';
        }

        if (self::mentions($text, ['payslip', 'pay slip', 'salary', 'net pay'])) {
            $topics[] = 'payslip';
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

    public static function isIdentityQuestion(string $question): bool
    {
        $text = mb_strtolower($question);

        return self::mentions($text, [
            'who am i',
            'my name',
            'account name',
            'my email',
            'what is my email',
            'my role',
            'my department',
            'my position',
            'date hired',
            'hire date',
            'signed in as',
            'which account',
        ]);
    }

    private static function hasRecordIntent(string $text): bool
    {
        return self::mentions($text, ['leave', 'dtr', 'attendance', 'overtime', 'hour', 'login', 'activity', 'log', 'history', 'record', 'status', 'name', 'payslip']);
    }

    private static function isInstructionQuestion(string $question): bool
    {
        $text = mb_strtolower($question);
        $asksHow = self::mentions($text, ['how do i', 'how to', 'how can i', 'where do i', 'where can i', 'where is']);
        $asksStatus = self::mentions($text, ['status', 'approved', 'pending', 'rejected', 'balance', 'remaining', 'history', 'last login']);

        return $asksHow && ! $asksStatus;
    }

    private static function wantsLookup(string $question): bool
    {
        $text = mb_strtolower($question);

        return self::mentions($text, ['find', 'search', 'look up', 'did i', 'was my', 'do i have', 'any ', 'show me', 'what did']);
    }

    private static function wantsDatabaseSearch(string $question): bool
    {
        $text = mb_strtolower($question);

        return (bool) preg_match('/\b(search|find|look up|look for|what did i ask|asked earlier|earlier about)\b/u', $text);
    }

    private static function asksAboutEarlierChat(string $question): bool
    {
        $text = mb_strtolower($question);

        return (bool) preg_match('/\b(asked|ask earlier|earlier|previous message|in this chat|what did i say)\b/u', $text);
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

    private static function greeting(User $user): string
    {
        $name = self::firstName($user);

        return 'Hello'.$name.'. I am AI Support. I can check your own records in the system and answer in plain language, including leave, attendance, payslips, documents, notifications, and how to use a page. What would you like me to look up?';
    }

    private static function identity(User $user): string
    {
        if ($user->id) {
            $user->loadMissing(['department', 'departmentPosition']);
        }

        $parts = ['You are signed in as '.($user->name ?: 'this account').'.'];
        if (filled($user->email)) {
            $parts[] = 'The email on this account is '.$user->email.'.';
        }
        if (filled($user->role)) {
            $parts[] = 'The role is '.$user->role.'.';
        }

        $department = trim((string) ($user->department->name ?? ''));
        if ($department !== '') {
            $parts[] = 'The department on file is '.$department.'.';
        }

        $position = $user->id ? trim((string) ($user->payslipPositionLabel() ?? '')) : '';
        if ($position !== '') {
            $parts[] = 'The position on file is '.$position.'.';
        }

        if ($user->date_hired) {
            $parts[] = 'The hire date on file is '.self::date($user->date_hired).'.';
        }

        $parts[] = 'I only read the account you are signed in with, and I cannot see passwords or security codes.';

        return implode(' ', $parts);
    }

    /**
     * @param  list<array{area: string, sentence: string, score: int}>  $hits
     * @param  list<string>  $topics
     * @return list<array{area: string, sentence: string, score: int}>
     */
    private static function usefulHits(array $hits, array $topics): array
    {
        $covered = [];
        if (in_array('leave_history', $topics, true) || in_array('leave_balance', $topics, true) || in_array('overtime', $topics, true)) {
            $covered[] = 'leave';
        }
        if (in_array('attendance', $topics, true)) {
            $covered[] = 'attendance';
            $covered[] = 'time request';
        }
        if (in_array('payslip', $topics, true)) {
            $covered[] = 'payslip';
        }
        if (in_array('activity', $topics, true)) {
            $covered[] = 'activity';
        }
        if (in_array('identity', $topics, true)) {
            $covered[] = 'account';
        }

        return array_values(array_filter($hits, function (array $hit) use ($covered) {
            return ! in_array($hit['area'] ?? '', $covered, true);
        }));
    }

    /**
     * @param  list<array{area: string, sentence: string, score?: int}>  $hits
     */
    private static function speakHits(User $user, string $question, array $hits, bool $additional = false): string
    {
        $lead = $additional
            ? 'I also checked the rest of your records'
            : 'I checked your records'.self::firstName($user);

        $asked = self::clip($question, 140);
        $lines = [$lead.' for "'.$asked.'".'];

        if (count($hits) === 1) {
            $lines[] = $hits[0]['sentence'];
        } else {
            $lines[] = 'Here is what I found:';
            foreach ($hits as $hit) {
                $lines[] = '- '.$hit['sentence'];
            }
        }

        $lines[] = 'If you want a different date or request, tell me and I will search again.';

        return implode("\n", $lines);
    }

    /**
     * @param  array{hits?: list<mixed>, terms?: list<string>, areas?: list<string>}  $search
     */
    private static function searchedFallback(User $user, string $question, array $search): string
    {
        $guide = self::specificGuide($user, $question);
        if (is_string($guide) && $guide !== '') {
            return $guide;
        }

        $asked = self::clip($question, 180);
        $areas = $search['areas'] ?? [];
        $areaText = $areas !== [] ? implode(', ', $areas) : 'your account records';

        return 'I am AI Support. You asked: '.$asked."\n\n"
            .'I searched '.$areaText.' for the account you are signed in with, and I did not find a record that matches that. '
            .'If you meant a leave request, DTR date, payslip, document, or notification, tell me the date or the name of the item and I will search again. '
            .'I only use your own records. If this needs a staff action, keep this chat open and a support member can continue from here.';
    }

    private static function specificGuide(User $user, string $question): ?string
    {
        $text = mb_strtolower($question);

        if (self::mentions($text, ['thank', 'thanks', 'salamat'])) {
            return 'You are welcome. Ask me about your leave, attendance, overtime, payslips, documents, account activity, or how to use a page in the system.';
        }

        if (self::mentions($text, ['who are you', 'who is answering', 'are you a bot', 'ai support', 'are you human', 'what can you do', 'what can you answer'])) {
            return 'I am AI Support. I search the records for the account you are signed in with and answer from what I find. A staff member can also reply here.';
        }

        if (self::mentions($text, ['24 hour', '24 hours', 'advance notice', 'file tomorrow', 'same day', 'same-day', 'file today'])) {
            return 'Most leave and work requests must be filed at least 24 hours before the start date, which means the start date must be tomorrow or later. Sick Leave can be filed for past dates, today, or future dates. Maternity Leave, Paternity Leave, Leave Credits Convert to Cash, Overtime, Additional Time, and Travel keep their own filing windows. Open Leave Requests to file.';
        }

        if (self::mentions($text, ['reason required', 'need a reason', 'reason optional', 'why is reason', 'without a reason'])) {
            return 'Reason is required for leave and work requests, except Maternity Leave, Paternity Leave, and Leave Credits Convert to Cash. Travel asks for the location of travel. Open Leave Requests, choose the request type, and complete the required details before submitting.';
        }

        if (self::mentions($text, ['how do i file', 'how to file', 'file a leave', 'file leave', 'new leave', 'submit a request', 'where is leave', 'where can i file'])) {
            return 'Open Leave Requests, choose New Request, select the request type, enter the dates and reason, then submit. Sick Leave can start on a past date, today, or a future date. Most other request types must start tomorrow or later. I can also check the status of requests you already filed.';
        }

        if (self::mentions($text, ['how do i time', 'how to time', 'file dtr', 'submit dtr', 'where is dtr', 'open dtr', 'time in page'])) {
            return 'Open DTR to view or file your time record. I can also check whether a DTR entry exists for today and show the recorded time in and time out.';
        }

        if (self::mentions($text, ['password', 'forgot password', 'cannot login', "can't login", 'cannot log in', "can't log in", 'sign in problem', 'locked out'])) {
            return 'Use Forgot password on the login page to reset your password. If you can still sign in, open your profile to update your account details. I cannot see or send passwords.';
        }

        if (self::mentions($text, ['profile', 'change name', 'update email', 'profile picture']) || (self::mentions($text, ['my account']) && ! self::isIdentityQuestion($text))) {
            return 'Open your profile to review and update your account details. I can also tell you the name, email, role, and department on the account you are signed in with.';
        }

        if (self::mentions($text, ['payslip', 'salary', 'pay slip', 'payslips']) && self::isInstructionQuestion($question)) {
            if (! $user->isStaffMember()) {
                return 'Payslips are available on employee accounts. I can still check the leave, DTR, and activity records for the account you are signed in with.';
            }

            return 'Open Payslips to view the payslips released to your account. I can also look up the payslip periods stored for your account.';
        }

        if (self::mentions($text, ['document request', 'request a document', 'coe', 'certificate of employment']) && self::isInstructionQuestion($question)) {
            return 'Open Document Requests to submit or track a document request for your account. I can also check the document requests already saved for you.';
        }

        if (self::mentions($text, ['document', 'nda', 'handbook', 'policy', 'agreement', 'contract']) && self::isInstructionQuestion($question)) {
            return 'Open Documents to review the NDA, agreement, handbook, and policy files assigned to your account. Tell me the document name if you want me to check whether it is signed.';
        }

        if (self::mentions($text, ['file storage', 'upload file', 'my files', 'shared file', 'download file']) && self::isInstructionQuestion($question)) {
            return 'Open File Storage to upload, organize, share, and download files for your account. I can also search the file names saved for your account.';
        }

        if (self::mentions($text, ['quiz', 'exam', 'quiz code', 'assigned quiz']) && self::isInstructionQuestion($question)) {
            return 'Open Quizzes to see assigned quizzes, or use Enter quiz code if an instructor gave you a code. I can also check the quizzes assigned to your account.';
        }

        if (self::mentions($text, ['notification', 'bell']) && self::isInstructionQuestion($question)) {
            return 'Use the bell icon in the top bar to read notifications. I can also search the notifications saved for your account.';
        }

        if (self::mentions($text, ['forum', 'announcement']) && self::isInstructionQuestion($question)) {
            return 'Open Forum to read and join discussions. Teachers also use Announcements for class updates. I can search published announcements if you ask about one.';
        }

        if (self::mentions($text, ['feedback']) && self::isInstructionQuestion($question)) {
            return 'Open Feedback to send a comment about the system. I can also check feedback you already sent.';
        }

        if (self::mentions($text, ['reopen', 'close ticket', 'this ticket', 'support ticket'])) {
            return 'This chat stays open while support is handling it. If it was closed, use Request to Reopen and enter the reason. I can continue answering while the ticket is open.';
        }

        if (self::mentions($text, ['printer', 'hardware', 'wifi', 'wi-fi', 'internet is down', 'computer is broken'])) {
            return 'I cannot repair equipment or change office devices from this chat. Your message is saved so a staff member can follow up. I can still answer questions about your account, records, and how to use the system.';
        }

        return null;
    }

    private static function leaveBalance(User $user): string
    {
        if (! $user->isStaffMember()) {
            return 'Leave credits apply to employee accounts. I can still check your leave request history if you ask about a request.';
        }

        if (! $user->id) {
            return 'I can check leave credits once this account is loaded from the system.';
        }

        $summary = StaffLeaveCredits::summaryForUser($user);
        $year = (int) $summary['year'];

        return sprintf(
            'You have %s available to file for %d. Your allowance is %s, you have used %s, %s remain, and pending requests are holding %s.',
            self::days((float) $summary['available']),
            $year,
            self::days((float) $summary['allowance']),
            self::days((float) $summary['used']),
            self::days((float) $summary['remaining']),
            self::days((float) $summary['pending'])
        );
    }

    private static function leaveHistory(User $user, string $question): string
    {
        if (! $user->id) {
            return 'I can check leave requests once this account is loaded from the system.';
        }

        $query = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        $status = ChatSupportSearch::mentionedStatus($question);
        $askingWhether = (bool) preg_match('/\b(was|were|is|are|did)\b/u', mb_strtolower($question));
        if (! $askingWhether && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $date = ChatSupportSearch::mentionedDate($question);
        if ($date) {
            $query->whereDate('start_date', '<=', $date->toDateString())
                ->where(function ($inner) use ($date) {
                    $inner->whereDate('end_date', '>=', $date->toDateString())
                        ->orWhere(function ($same) use ($date) {
                            $same->whereNull('end_date')->whereDate('start_date', $date->toDateString());
                        });
                });
        }

        $requests = $query->limit(12)->get();
        $requests = $requests->filter(function (LeaveRequest $request) use ($question) {
            return self::leaveMatchesQuestion($request, $question);
        })->take(5)->values();

        if ($requests->isEmpty()) {
            $any = LeaveRequest::query()->where('user_id', $user->id)->exists();

            return $any
                ? 'I searched your leave requests and none of them match that question.'
                : 'I searched your leave requests and there are none on this account yet.';
        }

        if ($requests->count() === 1) {
            $request = $requests->first();
            if ($askingWhether && in_array($status, ['pending', 'approved', 'rejected'], true) && $request->status !== $status) {
                return 'No. '.self::leaveSentence($request);
            }
            if ($askingWhether && $status !== null && $request->status === $status) {
                return 'Yes. '.self::leaveSentence($request);
            }

            return 'I found one matching leave request. '.self::leaveSentence($request);
        }

        $lines = ['I searched your leave requests and found these:'];
        foreach ($requests as $request) {
            $lines[] = '- '.self::leaveSentence($request);
        }

        return implode("\n", $lines);
    }

    private static function leaveMatchesQuestion(LeaveRequest $request, string $question): bool
    {
        $text = mb_strtolower($question);
        $label = mb_strtolower($request->type_label.' '.$request->type.' '.str_replace('_', ' ', (string) $request->type));
        $types = [
            'sick' => 'sick',
            'vacation' => 'vacation',
            'maternity' => 'maternity',
            'paternity' => 'paternity',
            'work from home' => 'work from home',
            'wfh' => 'work from home',
            'overtime' => 'overtime',
            'offset' => 'offset',
            'absent' => 'absent',
            'travel' => 'travel',
        ];

        foreach ($types as $needle => $expected) {
            if (str_contains($text, $needle) && ! str_contains($label, $expected) && ! str_contains($label, str_replace(' ', '_', $expected))) {
                return false;
            }
        }

        $terms = ChatSupportSearch::terms($question);
        $generic = ['leave', 'request', 'status', 'pending', 'approved', 'rejected', 'sick', 'vacation', 'history'];
        $specific = array_values(array_diff($terms, $generic));
        if ($specific === []) {
            return true;
        }

        $haystack = mb_strtolower($label.' '.$request->reason.' '.$request->admin_notes.' '.$request->status);
        foreach ($specific as $term) {
            if (str_contains($haystack, $term)) {
                return true;
            }
        }

        return false;
    }

    private static function leaveSentence(LeaveRequest $request): string
    {
        $start = self::date($request->start_date);
        $end = $request->end_date ? self::date($request->end_date) : null;
        $range = $end && $end !== $start ? $start.' to '.$end : ($start ?: 'no date');
        $sentence = $request->type_label.' for '.$range.' is '.$request->status.'.';
        if (filled($request->reason)) {
            $sentence .= ' Reason: '.self::clip((string) $request->reason, 140).'.';
        }
        if ($request->status === 'rejected' && filled($request->admin_notes)) {
            $sentence .= ' Review note: '.self::clip((string) $request->admin_notes, 140).'.';
        }

        return $sentence;
    }

    private static function overtime(User $user): string
    {
        if (! $user->isStaffMember() && ! $user->isStudent()) {
            return 'Overtime balance is available for employee and student accounts.';
        }

        if (! $user->id) {
            return 'I can check overtime once this account is loaded from the system.';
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
            'Your overtime balance is %s. Approved overtime is %s, approved offset is %s, and pending offset is holding %s.',
            self::hoursMinutes($balance),
            self::hoursMinutes($earnedMinutes),
            self::hoursMinutes((int) round($offsetHours * 60)),
            self::hoursMinutes($pendingMinutes)
        );
    }

    private static function attendance(User $user, string $question): string
    {
        if (! $user->id) {
            return 'I can check attendance once this account is loaded from the system.';
        }

        $date = ChatSupportSearch::mentionedDate($question) ?? (preg_match('/\btoday\b/u', mb_strtolower($question)) ? Carbon::today() : null);
        $focus = $date ?? Carbon::today();

        $record = Dtr::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $focus)
            ->orderByDesc('id')
            ->first();

        $recent = Dtr::query()
            ->where('user_id', $user->id)
            ->orderByDesc('date')
            ->limit(3)
            ->get();

        if (! $record && $recent->isEmpty()) {
            return 'I searched your attendance records and there are no DTR entries on this account yet.';
        }

        $when = $date ? self::date($focus) : 'today, '.self::date($focus);
        if ($record) {
            $answer = 'Your DTR for '.$when.' is '.($record->status ?: 'recorded').'. Time in is '.self::clock($record->time_in).' and time out is '.self::clock($record->time_out).'.';
        } else {
            $answer = 'I searched your DTR and there is no entry for '.$when.'.';
        }

        $others = [];
        foreach ($recent as $recentRecord) {
            if ($record && (int) $recentRecord->id === (int) $record->id) {
                continue;
            }
            $others[] = self::date($recentRecord->date).' is '.($recentRecord->status ?: 'recorded').', time in '.self::clock($recentRecord->time_in).', time out '.self::clock($recentRecord->time_out);
        }

        if ($others !== [] && $date === null) {
            $answer .= ' Recent entries: '.implode('; ', $others).'.';
        }

        return $answer;
    }

    private static function payslips(User $user, string $question): string
    {
        if (! $user->isStaffMember()) {
            return 'Payslips are available on employee accounts. I can still check the leave, DTR, and activity records for the account you are signed in with.';
        }

        if (! $user->id) {
            return 'I can check payslips once this account is loaded from the system.';
        }

        $payslips = EmployeePayslip::query()
            ->where('user_id', $user->id)
            ->orderByDesc('period_start')
            ->limit(3)
            ->get();

        if ($payslips->isEmpty()) {
            return 'I searched your payslips and there are none released to this account yet. You can also open Payslips to check again later.';
        }

        $asksAmount = (bool) preg_match('/\b(how much|amount|net pay|gross|salary|take home|take-home)\b/u', mb_strtolower($question));
        $latest = $payslips->first();
        $period = $latest->period_start && $latest->period_end
            ? self::date($latest->period_start).' to '.self::date($latest->period_end)
            : 'the latest period';
        $answer = 'Your latest payslip covers '.$period.'.';
        $answer .= $latest->signed_at ? ' It has been signed.' : ' It is not signed yet.';
        if ($asksAmount && $latest->net_pay !== null) {
            $answer .= ' The net pay on that payslip is '.$latest->net_pay.'.';
        } else {
            $answer .= ' Open Payslips if you want the full breakdown.';
        }

        if ($payslips->count() > 1) {
            $answer .= ' I found '.$payslips->count().' recent payslips on this account.';
        }

        return $answer;
    }

    private static function training(User $user): string
    {
        if (! $user->isStudent()) {
            return 'Training hours apply to student accounts. I can check your attendance if you ask about DTR.';
        }

        $summary = StudentTrainingProgress::summary($user);

        return sprintf(
            'Your training records show %s required hours, %s logged hours, and %s hours still remaining.',
            self::hours((float) $summary['required']),
            self::hours((float) $summary['logged']),
            self::hours((float) $summary['remaining'])
        );
    }

    private static function activity(User $user, string $question = ''): string
    {
        if (! $user->id) {
            return 'I can check account activity once this account is loaded from the system.';
        }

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
                ? 'I searched your account activity and found no sign-in records.'
                : 'I searched your account activity and found no recent log entries.';
        }

        if ($loginQuestion) {
            $latest = $activities->first();
            $when = $latest->created_at
                ? $latest->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A')
                : 'an unknown time';

            return 'The latest sign-in activity I can see is '.self::activityLabel($latest, $user).' on '.$when.'.';
        }

        $lines = ['I searched your recent account activity and found these:'];
        foreach ($activities as $activity) {
            $when = $activity->created_at
                ? $activity->created_at->timezone(config('app.timezone'))->format('M j, Y g:i A')
                : 'unknown time';
            $lines[] = '- '.$when.': '.self::clip(self::activityLabel($activity, $user), 140);
        }

        return implode("\n", $lines);
    }

    private static function activityLabel(UserActivity $activity, User $user): string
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

        return $summary;
    }

    private static function firstName(User $user): string
    {
        $name = trim((string) $user->name);
        if ($name === '') {
            return '';
        }

        $first = explode(' ', $name)[0];

        return ', '.$first;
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
