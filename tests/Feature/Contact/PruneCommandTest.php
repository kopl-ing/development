<?php

declare(strict_types=1);

use Kopling\Contact\Extension;
use Kopling\Contact\Message;
use Kopling\Core\Settings\Settings;

function contactMessageAged(int $days): Message
{
    $message = Message::create(['email' => 'a@example.test', 'subject' => 'other', 'body' => 'Hello there, friends']);
    $message->forceFill(['created_at' => now()->subDays($days)])->save();

    return $message;
}

it('deletes messages older than the retention setting', function () {
    $old = contactMessageAged(8);
    $recent = contactMessageAged(6);

    $this->artisan('kopling:contact:prune')->assertSuccessful();

    expect(Message::find($old->id))->toBeNull()
        ->and(Message::find($recent->id))->not->toBeNull();
});

it('follows a changed retention setting', function () {
    Settings::set(Extension::ID.'::retention-days', '2');
    contactMessageAged(3);

    $this->artisan('kopling:contact:prune')->assertSuccessful();

    expect(Message::count())->toBe(0);
});

it('only counts with --dry-run', function () {
    contactMessageAged(30);

    $this->artisan('kopling:contact:prune', ['--dry-run' => true])
        ->expectsOutputToContain('1 message(s)')
        ->assertSuccessful();

    expect(Message::count())->toBe(1);
});
