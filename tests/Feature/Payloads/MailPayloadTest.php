<?php

use Illuminate\Mail\SentMessage;
use LaraDumps\LaraDumps\Payloads\MailPayload;
use Symfony\Component\Mailer\{Envelope, SentMessage as SymfonySentMessage};
use Symfony\Component\Mime\{Address, Email};

function mailAttachments(Email $email): array
{
    $email->from('shop@example.com')->to('ana@example.com')->html('<p>Hi</p>');
    $envelope = new Envelope(new Address('shop@example.com'), [new Address('ana@example.com')]);
    $payload = new MailPayload(new SentMessage(new SymfonySentMessage($email, $envelope)), [], 'id-1');

    return $payload->content()['attachments'];
}

it('reads an attachment given as an open stream', function () {
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, 'invoice 42');
    rewind($stream);

    $attachments = mailAttachments((new Email())->attach($stream, 'invoice.txt'));

    expect($attachments)->toBe([['body' => base64_encode('invoice 42'), 'path' => null, 'filename' => 'invoice.txt']]);
});

it('keeps the path of a file and the body of a string', function () {
    $attachments = mailAttachments((new Email())->attachFromPath(__FILE__)->attach('text', 'note.txt'));

    expect($attachments[0]['path'])->toBe(__FILE__)
        ->and($attachments[0]['body'])->toBeNull()
        ->and($attachments[1]['body'])->toBe(base64_encode('text'));
});
