<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens\Plugins;

use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Auth, Event};
use LaraDumps\LaraDumps\Lens\{Lens, LensPlugin, LensScreen};
use LaraDumps\LaraDumps\Observers\GateObserver;

final class PermissionsPlugin implements LensPlugin
{
    public const string SCREEN = 'permissions';

    public function id(): string
    {
        return 'permissions';
    }

    public function label(): string
    {
        return 'Permissions';
    }

    public function register(): void
    {
        Event::listen(GateEvaluated::class, static function (GateEvaluated $event): void {
            if (Lens::recording() && GateObserver::resultOf($event->result) === 'denied') {
                self::recordDenied($event);
            }
        });

        Lens::extend(self::SCREEN, static fn (LensScreen $screen) => self::build($screen));
    }

    /** @return list<string> */
    public function detects(): array
    {
        return [];
    }

    private static function recordDenied(GateEvaluated $event): void
    {
        self::screen()->row(
            [$event->ability, GateObserver::targetOf($event->arguments), GateObserver::messageOf($event->result)],
            badge: 'danger',
            columns: ['Denied ability', 'Arguments', 'Message'],
        );
    }

    private static function build(LensScreen $screen): void
    {
        $denied = $screen->itemCount();
        $user = self::currentUser();

        $screen->label('Permissions')->icon('auth')->kv([
            ...($user instanceof Model ? self::userItems($user) : ['User' => 'guest', 'Guard' => Auth::getDefaultDriver()]),
            'Denied checks' => $denied,
        ], 'Signed in');
    }

    /** @return array<string, string> */
    private static function userItems(Model $user): array
    {
        $key = $user->getKey();
        $items = [
            'User' => $user::class.':'.(is_scalar($key) ? (string) $key : ''),
            'Guard' => Auth::getDefaultDriver(),
        ];

        foreach (['roles' => 'Roles', 'permissions' => 'Direct permissions'] as $relation => $label) {
            $names = self::loadedNames($user, $relation);
            if ($names !== null) {
                $items[$label] = $names === [] ? '—' : implode(', ', $names);
            }
        }

        return $items;
    }

    private static function currentUser(): mixed
    {
        $guard = Auth::guard();

        return $guard->hasUser() ? $guard->user() : null;
    }

    /** @return null|list<string> */
    private static function loadedNames(Model $user, string $relation): ?array
    {
        if (! $user->relationLoaded($relation)) {
            return null;
        }

        $related = $user->getRelation($relation);
        if (! is_iterable($related)) {
            return null;
        }

        $names = [];
        foreach ($related as $item) {
            $name = $item instanceof Model ? $item->getAttribute('name') : null;
            if (is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    private static function screen(): LensScreen
    {
        return Lens::screen(self::SCREEN, 'Permissions', 'auth');
    }
}
