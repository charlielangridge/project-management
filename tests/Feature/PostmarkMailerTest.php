<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Bridge\Postmark\Transport\PostmarkApiTransport;
use Tests\TestCase;

class PostmarkMailerTest extends TestCase
{
    public function test_postmark_mailer_uses_the_api_transport(): void
    {
        config(['services.postmark.token' => 'fake-postmark-token']);

        $this->assertInstanceOf(PostmarkApiTransport::class, Mail::mailer('postmark')->getSymfonyTransport());
    }
}
