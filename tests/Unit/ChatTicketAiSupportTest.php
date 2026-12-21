<?php

namespace Tests\Unit;

use App\Models\ChatTicket;
use Tests\TestCase;

class ChatTicketAiSupportTest extends TestCase
{
    public function test_new_tickets_keep_ai_support_active_by_default(): void
    {
        $ticket = new ChatTicket();

        $this->assertTrue($ticket->aiSupportIsActive());
    }

    public function test_taken_over_tickets_stop_ai_support(): void
    {
        $ticket = new ChatTicket(['ai_support_active' => false]);

        $this->assertFalse($ticket->aiSupportIsActive());
    }
}
