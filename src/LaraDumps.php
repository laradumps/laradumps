<?php

namespace LaraDumps\LaraDumps;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use LaraDumps\LaraDumps\Observers\ProfileObserver;
use LaraDumps\LaraDumps\Payloads\{ContextPayload, MailablePayload, MarkdownPayload, ModelPayload, ProfilePayload, RoutesPayload};
use LaraDumps\LaraDumps\Profile\ProfileManager;
use LaraDumps\LaraDumpsCore\LaraDumps as BaseLaraDumps;

/** @api */
class LaraDumps extends BaseLaraDumps
{
    protected function beforeWrite(mixed $args): Closure
    {
        return function () use ($args) {
            if ($args instanceof Model) {
                $payload = new ModelPayload($args);

                return [
                    $payload,
                    uniqid(),
                ];
            }

            return parent::beforeWrite($args)();
        };
    }

    /**
     * Send Routes
     */
    public function routes(mixed ...$except): self
    {
        $this->send(new RoutesPayload($except));

        return $this;
    }

    /**
     * Shows model attributes and relationship
     */
    public function model(Model ...$models): LaraDumps
    {
        foreach ($models as $model) {
            $payload = new ModelPayload($model);
            $this->send($payload);
        }

        return $this;
    }

    /**
     * Send rendered mailable
     */
    public function mailable(Mailable $mailable): self
    {
        $payload = new MailablePayload($mailable);

        $this->send($payload);

        return $this;
    }

    /*
     * Sends rendered markdown
     */
    public function markdown(string $markdown): self
    {
        $payload = new MarkdownPayload($markdown);
        $this->send($payload);

        return $this;
    }

    /**
     * Sends context information to the dump.
     */
    public function withContext(string|array ...$keys): static
    {
        $payload = new ContextPayload($keys);
        $this->send($payload);

        return $this;
    }

    public function startProfile(?string $label = null): self
    {
        app(ProfileObserver::class)->start($label);

        return $this;
    }

    public function stopProfile(): self
    {
        $profileData = app(ProfileObserver::class)->stop();

        if ($profileData !== []) {
            $payload = ProfilePayload::fromProfileData($profileData);
            $this->send($payload);
        }

        return $this;
    }

    public function captureProfileForTermination(): self
    {
        app(ProfileObserver::class)->finalize();

        return $this;
    }

    public function flushProfile(): self
    {
        $profileData = app(ProfileObserver::class)->buildData();

        if ($profileData !== []) {
            $this->send(ProfilePayload::fromProfileData($profileData));
        }

        return $this;
    }

    public function profile(Closure $callback, ?string $label = null): mixed
    {
        $this->startProfile($label);

        try {
            $result = $callback();
        } finally {
            $this->stopProfile();
        }

        return $result;
    }

    public function measure(string $name, callable $callback, string $type = 'app', array $metadata = []): mixed
    {
        return app(ProfileManager::class)->measure($name, $callback, $type, $metadata);
    }
}
