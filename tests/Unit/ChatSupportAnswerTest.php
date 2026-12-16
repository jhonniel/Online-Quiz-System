<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\ChatSupportAnswer;
use Tests\TestCase;

class ChatSupportAnswerTest extends TestCase
{
    public function test_leave_balance_questions_use_leave_credit_records(): void
    {
        $this->assertContains('leave_balance', ChatSupportAnswer::topics('How many leave credits do I have left?'));
    }

    public function test_leave_status_questions_use_request_history(): void
    {
        $this->assertContains('leave_history', ChatSupportAnswer::topics('Was my sick leave approved?'));
    }

    public function test_attendance_and_activity_questions_use_logs(): void
    {
        $this->assertContains('attendance', ChatSupportAnswer::topics('Did I time in today on my DTR?'));
        $this->assertContains('activity', ChatSupportAnswer::topics('When was my last login?'));
        $this->assertContains('activity', ChatSupportAnswer::topics('Show my recent account history'));
    }

    public function test_greeting_without_a_record_question_is_recognized(): void
    {
        $this->assertSame(['greeting'], ChatSupportAnswer::topics('Hello'));
    }

    public function test_questions_about_another_email_are_rejected(): void
    {
        $user = new User(['email' => 'test@example.com']);

        $this->assertTrue(ChatSupportAnswer::asksAboutAnotherAccount($user, 'What is the leave balance for other@example.com?'));
        $this->assertFalse(ChatSupportAnswer::asksAboutAnotherAccount($user, 'What is my leave balance for test@example.com?'));
    }

    public function test_unmatched_questions_do_not_invent_a_topic(): void
    {
        $this->assertSame([], ChatSupportAnswer::topics('Can you reset the office printer?'));
    }
}
