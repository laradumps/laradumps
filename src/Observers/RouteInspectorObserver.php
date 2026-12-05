<?php

namespace LaraDumps\LaraDumps\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use LaraDumps\LaraDumps\Lens\{Lens, LensScreen};
use LaraDumps\LaraDumpsCore\Actions\{Config, Redact};

class RouteInspectorObserver extends BaseObserver
{
    public function register(): void
    {
        Lens::extend('request', $this->buildRequestScreen(...));
    }

    private function buildRequestScreen(LensScreen $screen): void
    {
        if (! Lens::recording() || ! Config::lensObserver('request') || ! app()->bound('request')) {
            return;
        }

        $request = request();
        $route = $request->route();
        $screen->label('Request')->icon('map');
        $screen->kv($this->routeDetails($request, $route), 'Route & Request');

        $this->dumpRouteParameters($screen, $route);
        $this->dumpRequestBags($screen, $request);
    }

    /** @return array<string, string> */
    private function routeDetails(Request $request, ?Route $route): array
    {
        $name = $route?->getName();
        $action = $route?->getActionName();
        $info = [
            'Method' => $request->method(),
            'Path' => '/'.ltrim($request->path(), '/'),
            'Route' => is_string($name) && $name !== '' ? $name : '—',
            'Action' => is_string($action) && $action !== '' ? $action : '—',
        ];

        if ($route instanceof Route) {
            $middlewares = array_values(array_filter($route->gatherMiddleware(), is_string(...)));
            $info['Middleware'] = $middlewares !== [] ? implode(', ', $middlewares) : '—';
        }

        return $info;
    }

    private function dumpRouteParameters(LensScreen $screen, ?Route $route): void
    {
        $params = $route?->parameters() ?? [];
        if ($params === []) {
            return;
        }

        $formatted = [];
        foreach ($params as $key => $value) {
            $keyValue = $value instanceof Model ? $value->getKey() : null;
            $formatted[$key] = $value instanceof Model
                ? $value::class.'#'.(is_scalar($keyValue) ? (string) $keyValue : '')
                : $value;
        }
        $screen->kv($formatted, 'Route Parameters');
    }

    private function dumpRequestBags(LensScreen $screen, Request $request): void
    {
        $query = $request->query();
        if ($query !== []) {
            $screen->dump('Query String', Redact::apply($query)['value']);
        }

        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = count($values) === 1 ? $values[0] : $values;
        }
        if ($headers !== []) {
            $screen->dump('Headers', Redact::apply($headers)['value']);
        }

        if ($request->hasSession()) {
            $session = $request->session()->all();
            if ($session !== []) {
                $screen->dump('Session', Redact::apply($session)['value']);
            }
        }
    }
}
