<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Kopling\Contact\Extension;
use Kopling\Contact\Mail\NewMessage;
use Kopling\Contact\Message;
use Kopling\Core\People\Person;
use Kopling\Core\Settings\Settings;

function contactPost(array $overrides = []): array
{
    return [
        'subject' => 'question',
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'body' => 'How do I change my password?',
        'started' => encrypt(now()->subSeconds(30)->getTimestamp()),
        'website' => '',
        ...$overrides,
    ];
}

it('shows the form with the configured subjects', function () {
    Settings::set(Extension::ID.'::subjects', "kenner = Become an expert\nother = Other");

    $this->get('/contact')
        ->assertOk()
        ->assertSee('name="body"', false)
        ->assertSee('Become an expert')
        ->assertDontSee('A question');
});

it('prefills a known subject and a context from the link, and ignores unknown ones', function () {
    $this->get('/contact?subject=question&context=hockey')
        ->assertOk()
        ->assertSee('<option value="question" selected', false)
        ->assertSee('name="context" value="hockey"', false);

    $this->get('/contact?subject=nope&context=<script>')
        ->assertOk()
        ->assertDontSee('<option value="nope"', false)
        ->assertDontSee('name="context"', false);
});

it('prefills the name and email of a signed-in person', function () {
    $person = Person::create(['name' => 'Grace', 'email' => 'grace@example.test', 'password' => 'secret']);

    $this->actingAs($person)->get('/contact')
        ->assertSee('value="Grace"', false)
        ->assertSee('value="grace@example.test"', false);
});

it('stores a message and sends a notice without its content', function () {
    Mail::fake();
    Settings::set(Extension::ID.'::notify-address', 'owner@example.test');

    $this->post('/contact', contactPost(['context' => 'hockey']))
        ->assertRedirect('/contact');

    $message = Message::sole();
    expect($message->email)->toBe('ada@example.test')
        ->and($message->subject)->toBe('question')
        ->and($message->context)->toBe('hockey');

    Mail::assertSent(NewMessage::class, function (NewMessage $mail) use ($message) {
        $text = $mail->render();

        return $mail->hasTo('owner@example.test')
            && $mail->contactMessage->is($message)
            && str_contains($text, '/admin/contact/'.$message->id)
            && ! str_contains($text, 'ada@example.test')
            && ! str_contains($text, 'change my password');
    });
});

it('sends no mail without a notify address', function () {
    Mail::fake();

    $this->post('/contact', contactPost())->assertRedirect('/contact');

    expect(Message::count())->toBe(1);
    Mail::assertNothingSent();
});

it('keeps the message and still says sent when the mail fails', function () {
    Settings::set(Extension::ID.'::notify-address', 'owner@example.test');
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

    $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost())
        ->assertOk()
        ->assertSee('role="status"', false);

    expect(Message::count())->toBe(1);
});

it('returns only the form fragment with errors to htmx', function () {
    $response = $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost(['email' => 'not-an-email', 'body' => 'short']))
        ->assertOk()
        ->assertSee('id="kopling-contact-form"', false)
        ->assertSee('input-error', false)
        ->assertSee('value="not-an-email"', false);

    expect($response->getContent())->not->toContain('<html');
    expect(Message::count())->toBe(0);
});

it('redirects back with errors and input without htmx', function () {
    $this->post('/contact', contactPost(['subject' => 'unknown']))
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('subject')
        ->assertSessionHasInput('email', 'ada@example.test');

    expect(Message::count())->toBe(0);
});

it('refuses a message with too many links', function () {
    $this->post('/contact', contactPost(['body' => 'https://a.test https://b.test https://c.test www.d.test']))
        ->assertSessionHasErrors('body');

    expect(Message::count())->toBe(0);
});

it('pretends success but stores nothing when the honeypot is filled', function () {
    $this->post('/contact', contactPost(['website' => 'https://spam.test']))
        ->assertRedirect('/contact');

    expect(Message::count())->toBe(0);
});

it('pretends success but stores nothing when the form was filled in too fast or has no timestamp', function () {
    $this->post('/contact', contactPost(['started' => encrypt(now()->getTimestamp())]))->assertRedirect('/contact');
    $this->flushSession();
    $this->post('/contact', contactPost(['started' => 'garbage']))->assertRedirect('/contact');

    expect(Message::count())->toBe(0);
});

it('closes the form in the session for the cooldown after sending', function () {
    $this->post('/contact', contactPost());

    $this->get('/contact')
        ->assertOk()
        ->assertSee('role="status"', false)
        ->assertDontSee('name="body"', false);

    $this->post('/contact', contactPost(['body' => 'And another thing to say']));
    expect(Message::count())->toBe(1);

    $this->travel(61)->minutes();

    $this->get('/contact')->assertSee('name="body"', false);
});

it('throttles per IP address, also for htmx', function () {
    Settings::set(Extension::ID.'::per-hour', '2');

    foreach (range(1, 2) as $i) {
        $this->post('/contact', contactPost());
        $this->flushSession();
    }

    $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost())
        ->assertOk()
        ->assertSee('Try again in an hour');

    expect(Message::count())->toBe(2);
});

it('keeps the original timestamp after an error, so a quick fix is not taken for a bot', function () {
    $started = encrypt(now()->subSeconds(30)->getTimestamp());

    $html = $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost(['email' => 'bad', 'started' => $started]))
        ->getContent();

    expect($html)->toContain('name="started" value="'.$started.'"');

    $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost(['started' => $started]))
        ->assertSee('role="status"', false);

    expect(Message::count())->toBe(1);
});

it('focuses the thank-you block after an htmx send, but not on a later page load', function () {
    $this->withHeader('HX-Request', 'true')
        ->post('/contact', contactPost())
        ->assertSee('autofocus', false);

    $this->withoutHeader('HX-Request')
        ->get('/contact')
        ->assertSee('role="status"', false)
        ->assertDontSee('autofocus', false);
});
