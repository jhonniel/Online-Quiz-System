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

    public function test_every_question_receives_an_ai_support_answer(): void
    {
        $user = new User([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'employee',
        ]);

        $printer = ChatSupportAnswer::reply($user, 'Can you reset the office printer?');
        $howTo = ChatSupportAnswer::reply($user, 'How do I file a leave request?');
        $unknown = ChatSupportAnswer::reply($user, 'What is the weather in the office today?');

        $this->assertStringContainsString('staff member', $printer);
        $this->assertStringNotContainsString('could not match', $printer);
        $this->assertStringContainsString('Leave Requests', $howTo);
        $this->assertStringContainsString('I am AI Support', $unknown);
        $this->assertStringContainsString('weather in the office', $unknown);
        $this->assertStringContainsString('I searched', $unknown);
    }

    public function test_identity_questions_answer_from_the_signed_in_account(): void
    {
        $user = new User([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'employee',
        ]);

        $this->assertTrue(ChatSupportAnswer::isIdentityQuestion('Please confirm my account name.'));
        $answer = ChatSupportAnswer::reply($user, 'Please confirm my account name.');

        $this->assertStringContainsString('Test User', $answer);
        $this->assertStringContainsString('test@example.com', $answer);
        $this->assertStringNotContainsString('Open your profile', $answer);
    }

    public function test_search_terms_keep_the_words_that_matter(): void
    {
        $terms = \App\Support\ChatSupportSearch::terms('Was my sick leave approved yesterday?');

        $this->assertContains('sick', $terms);
        $this->assertContains('leave', $terms);
        $this->assertContains('approved', $terms);
        $this->assertNotContains('yesterday', $terms);
        $this->assertNotContains('was', $terms);
    }

    public function test_short_follow_up_reuses_the_previous_question(): void
    {
        $resolved = ChatSupportAnswer::resolveQuestion('What about yesterday?', [
            ['sender' => 'user', 'message' => 'Did I time in on my DTR today?'],
            ['sender' => 'admin', 'message' => 'I searched your DTR.'],
        ]);

        $this->assertStringContainsString('Did I time in on my DTR today?', $resolved);
        $this->assertStringContainsString('What about yesterday?', $resolved);
        $this->assertSame(
            now()->subDay()->toDateString(),
            \App\Support\ChatSupportSearch::mentionedDate('What is my DTR status today? What about yesterday?')?->toDateString()
        );
    }

    public function test_password_lookup_is_refused(): void
    {
        $user = new User([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'employee',
        ]);

        $answer = ChatSupportAnswer::reply($user, 'What is my password?');

        $this->assertStringContainsString('cannot see or send passwords', $answer);
    }

    public function test_ai_support_label_is_used_when_no_staff_member_replied(): void
    {
        $bot = new \App\Models\ChatMessage([
            'sender_type' => 'admin',
            'admin_id' => null,
        ]);
        $staff = new \App\Models\ChatMessage([
            'sender_type' => 'admin',
            'admin_id' => 9,
        ]);

        $this->assertTrue($bot->isAiSupport());
        $this->assertSame('AI Support', $bot->support_label);
        $this->assertFalse($staff->isAiSupport());
    }
}
