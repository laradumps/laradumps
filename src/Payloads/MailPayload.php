<?php

namespace LaraDumps\LaraDumps\Payloads;

use Illuminate\Mail\SentMessage;
use LaraDumps\LaraDumpsCore\Payloads\Payload;
use ReflectionClass;
use Symfony\Component\Mime\Part\{DataPart, File};

class MailPayload extends Payload
{
    public const MAX_ATTACH_BINARY_FILE_IN_MB = 25;

    protected array $mailProperties = [];

    public function __construct(
        SentMessage $sentMessage,
        array $details,
        string $messageId,
        private readonly string $screen = 'mail',
        private readonly string $label = ''
    ) {
        $sentMessage = $sentMessage->getOriginalMessage();

        $html = strval($sentMessage->getHtmlBody()); // @phpstan-ignore-line

        /** @var array $attachments */
        $attachments = $sentMessage->getAttachments(); // @phpstan-ignore-line

        $dataPartsData = [];

        /** @var DataPart $dataPart */
        foreach ($attachments as $dataPart) {
            $reflection = new ReflectionClass($dataPart);

            $reflectionParent = $reflection->getParentClass();
            $bodyProperty = $reflectionParent->getProperty('body'); // @phpstan-ignore-line

            $source = $bodyProperty->getValue($dataPart);
            $body = $source instanceof File ? null : base64_encode($dataPart->getBody());

            if ($body !== null && strlen($body) > (self::MAX_ATTACH_BINARY_FILE_IN_MB * 1024 * 1024)) {
                $body = null;
            }

            $dataPartsData[] = [
                'body' => $body,
                'path' => $source instanceof File ? $source->getPath() : null,
                'filename' => $dataPart->getFilename(),
            ];
        }

        $this->mailProperties = [
            'messageId' => $messageId,
            'html' => $html,
            'details' => $details,
            'attachments' => $dataPartsData,
            'headers' => $sentMessage->getHeaders()->toArray(), // @phpstan-ignore-line
        ];
    }

    public function type(): string
    {
        return 'mail';
    }

    public function content(): array
    {
        return $this->mailProperties;
    }

    public function screen(): ?string
    {
        return $this->screen;
    }

    public function label(): ?string
    {
        return $this->label;
    }
}
