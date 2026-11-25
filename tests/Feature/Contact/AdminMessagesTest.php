<?php

declare(strict_types=1);

use Kopling\Contact\Message;
use Kopling\Core\People\Group;
use Kopling\Core\People\Person;

function personWithReadMessages(): Person
{
    $person = Person::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => 'secret']);

    $group = Group::create(['name' => 'Site Admins']);
    $group->givePermissionTo('kopling-admin::access-admin');
    $group->givePermissionTo('kopling-contact::read-messages');
    $person->groups()->attach($group);

    return $person;
}

function contactMessage(array $attributes = []): Message
{
    return Message::create([
        'name' => 'Grace',
        'email' => 'grace@example.test',
        'subject' => 'question',
        'body' => 'Where do I find the settings?',
        ...$attributes,
    ]);
}

it('denies a person with access-admin but not read-messages', function () {
    $person = Person::create(['name' => 'Bob', 'email' => 'bob@example.test', 'password' => 'secret']);
    $group = Group::create(['name' => 'Just Admin Access']);
    $group->givePermissionTo('kopling-admin::access-admin');
    $person->groups()->attach($group);

    $this->actingAs($person)->get('/admin/contact')->assertForbidden();
    $this->actingAs($person)->get('/admin/contact/'.contactMessage()->id)->assertForbidden();
});

it('lists messages with their subject label and open count', function () {
    contactMessage();
    contactMessage(['handled_at' => now(), 'body' => 'Already answered']);

    $this->actingAs(personWithReadMessages())->get('/admin/contact')
        ->assertOk()
        ->assertSee('A question')
        ->assertSee('Where do I find the settings?')
        ->assertSee('One open message.')
        ->assertSee('deleted after 7 days');
});

it('shows a message with a reply link', function () {
    $message = contactMessage(['context' => 'hockey']);

    $this->actingAs(personWithReadMessages())->get('/admin/contact/'.$message->id)
        ->assertOk()
        ->assertSee('Where do I find the settings?')
        ->assertSee('hockey')
        ->assertSee('mailto:grace@example.test?subject=Re%3A%20A%20question', false);
});

it('toggles a message between handled and open', function () {
    $message = contactMessage();
    $admin = personWithReadMessages();

    $this->actingAs($admin)->post('/admin/contact/'.$message->id.'/handled')->assertRedirect();
    expect($message->fresh()->handled_at)->not->toBeNull();

    $this->actingAs($admin)->post('/admin/contact/'.$message->id.'/handled');
    expect($message->fresh()->handled_at)->toBeNull();
});

it('deletes a message', function () {
    $message = contactMessage();

    $this->actingAs(personWithReadMessages())
        ->post('/admin/contact/'.$message->id.'/delete')
        ->assertRedirect('/admin/contact');

    expect(Message::count())->toBe(0);
});
