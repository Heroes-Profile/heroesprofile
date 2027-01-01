<?php

namespace App\Support;

use App\Services\GlobalDataService;

/**
 * The docs page as one Markdown file, small enough to hand to an LLM.
 *
 * Built from the same spec and variables the page renders. What the spec repeats
 * per endpoint (shared parameters, standard errors, one schema per hero) is
 * written once.
 */
class ApiMarkdown
{
    /** On every endpoint, so described once at the top */
    private const SHARED_PARAMETERS = ['mode', 'lang'];

    /** Enums longer than this are listed in Variables, as on the docs page */
    private const LONG_ENUM = 10;

    /** Same-shaped siblings beyond this are keys of a map (heroes, maps), not fields */
    private const MAX_NAMED_SIBLINGS = 12;

    /** @var array<string, string> status => its most common description */
    private array $standardErrors;

    /** @var array<int, string> */
    private array $variableNames;

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, array<string, mixed>>  $variables
     */
    public function __construct(private readonly array $spec, private readonly array $variables)
    {
        $this->standardErrors = $this->standardErrors();
        $this->variableNames = array_column($variables, 'name');
    }

    public function render(): string
    {
        return implode("\n\n", array_filter([
            $this->gettingStarted(),
            $this->errors(),
            $this->variables(),
            $this->endpoints(),
        ]))."\n";
    }

    private function gettingStarted(): string
    {
        $base = $this->baseUrl();
        $weeks = GlobalDataService::REPLAY_RETENTION_WEEKS;
        $shared = implode("\n", array_map(fn (array $parameter) => $this->parameter($parameter), $this->sharedParameters()));

        return <<<MD
        # Heroes Profile API

        Heroes of the Storm statistics, replay data, talent builds and player profiles. This file describes every public endpoint. The same documentation for people: https://www.heroesprofile.com/Api/Docs

        ## Getting started

        - Base URL: `{$base}`. Every path below is relative to it: `/heroes` means `{$base}/heroes`, not `https://www.heroesprofile.com/heroes`, which is the website.
        - Authentication: send `Authorization: Bearer <key>` with every call, using a key from https://www.heroesprofile.com/Api/Account. Endpoints marked "no key needed" are the exception.
        - Use only the endpoints and parameters listed here.
        - Parameters of type `array` take one value or several separated by commas: `game_type=sl,qm`.
        - Limits: 60 requests a minute unless the endpoint says otherwise, or your plan allows more. Each endpoint also has a weekly allowance that depends on the plan: https://www.heroesprofile.com/Api/EndpointLimits
        - A response with the header `X-HP-Data-Source: fixture` is example data: the account has not switched to live data.
        - Patches: global statistics cover the current major patch and the one before it. Anything older answers `timeframe_unavailable`. `/patches` lists the patches, and its `oldest_patch` the first build each endpoint accepts.
        - Jobs: endpoints that list a 202 response can answer with a `job_id` instead of data when the query is slow. Poll `/jobs/{jobId}` until it answers 200, waiting the `Retry-After` seconds between polls. Polling costs no quota.
        - Replay files: `/download/replay` only has files uploaded in the last {$weeks} weeks. Older matches keep their data in `/replay/{replayID}`, but not the file.
        - `/replays` has no region or rank filter. Filter on `region` in its response, and read `player_mmr` from `/replay/{replayID}` for rank.

        ```
        curl -H "Authorization: Bearer <key>" "{$base}/heroes"
        ```

        Parameters every endpoint accepts unless it says otherwise:

        {$shared}
        MD;
    }

    private function errors(): string
    {
        $lines = ['## Errors', '', 'Errors are JSON: `{"error": {"code": "...", "message": "..."}}`. Branch on `code`, never on `message`. Endpoints only list a status below when it differs from this.', ''];

        foreach ($this->standardErrors as $status => $description) {
            $lines[] = "- {$status}: {$description}";
        }

        return implode("\n", $lines);
    }

    private function variables(): string
    {
        $sections = ["## Variables\n\nThe values parameters accept."];

        foreach ($this->variables as $variable) {
            $also = isset($variable['also']) ? " (also: {$variable['also']})" : '';
            $values = isset($variable['pairs'])
                ? implode(', ', array_map(fn ($value, $label) => "`{$value}` = {$label}", array_keys($variable['pairs']), $variable['pairs']))
                : implode(', ', array_map(fn ($value) => "`{$value}`", $variable['values'] ?? []));

            $sections[] = "### {$variable['name']}{$also}\n\n{$variable['summary']}\n\nUsed by: {$variable['used_by']}\n\n{$values}";
        }

        return implode("\n\n", $sections);
    }

    private function endpoints(): string
    {
        $groups = array_fill_keys(array_column($this->spec['tags'] ?? [], 'name'), []);

        foreach ($this->spec['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                $groups[$operation['tags'][0] ?? 'Other'][$path.' '.$method] = $this->endpoint($path, $method, $operation);
            }
        }

        $sections = [];
        foreach (array_filter($groups) as $name => $endpoints) {
            ksort($endpoints);
            $sections[] = "## {$name}\n\n".implode("\n\n", $endpoints);
        }

        return implode("\n\n", $sections);
    }

    /** @param  array<string, mixed>  $operation */
    private function endpoint(string $path, string $method, array $operation): string
    {
        $blocks = ['### '.strtoupper($method).' '.$path];
        $blocks[] = implode("\n\n", array_filter([$operation['summary'] ?? '', $operation['description'] ?? '']));

        $facts = [];
        if (($operation['security'] ?? null) === []) {
            $facts[] = 'No key needed.';
        }
        if (isset($operation['x-endpoint-key'])) {
            $facts[] = "Allowance: `{$operation['x-endpoint-key']}`.";
        }
        if (isset($operation['x-rate-limit'])) {
            $facts[] = "Rate limit: {$operation['x-rate-limit']}";
        }
        $blocks[] = implode(' ', $facts);

        $parameters = $operation['parameters'] ?? [];
        $own = array_filter($parameters, fn (array $parameter) => ! in_array($parameter['name'], self::SHARED_PARAMETERS, true));
        if ($own !== []) {
            $blocks[] = "Parameters:\n".implode("\n", array_map(fn (array $parameter) => $this->parameter($parameter), $own));
        }

        $missing = array_diff(self::SHARED_PARAMETERS, array_column($parameters, 'name'));
        if ($missing !== []) {
            $blocks[] = 'Does not take '.implode(' or ', array_map(fn (string $name) => "`{$name}`", $missing)).'.';
        }

        foreach ($operation['requestBody']['content'] ?? [] as $type => $content) {
            $blocks[] = "Request body (`{$type}`):\n".implode("\n", $this->fields($content['schema'] ?? []));
        }

        foreach ($operation['responses'] ?? [] as $status => $response) {
            $blocks[] = $this->response((string) $status, $response);
        }

        return implode("\n\n", array_filter($blocks));
    }

    /** @param  array<string, mixed>  $response */
    private function response(string $status, array $response): string
    {
        $description = $response['description'] ?? '';

        if (($this->standardErrors[$status] ?? null) === $description) {
            return '';
        }

        $type = array_key_first($response['content'] ?? []);
        $schema = $type === null ? [] : ($response['content'][$type]['schema'] ?? []);
        // The error body is described once, at the top
        $fields = isset($schema['$ref']) ? [] : $this->fields($schema);
        $list = $this->isList($schema) ? ' A list of:' : '';
        $format = $type !== null && $type !== 'application/json' ? " (`{$type}`)" : '';

        return rtrim("{$status}{$format}: {$description}{$list}\n".implode("\n", $fields));
    }

    /** @param  array<string, mixed>  $parameter */
    private function parameter(array $parameter): string
    {
        $schema = $parameter['schema'] ?? [];
        $notes = array_filter([
            isset($schema['type']) ? $this->type($schema) : null,
            ($parameter['in'] ?? 'query') !== 'query' ? 'in '.$parameter['in'] : null,
            ($parameter['required'] ?? false) ? 'required' : null,
            ($parameter['deprecated'] ?? false) ? 'deprecated' : null,
        ]);

        $line = "- `{$parameter['name']}` (".implode(', ', $notes).')';
        $line .= isset($parameter['description']) ? ": {$parameter['description']}" : '';

        if (isset($schema['enum'])) {
            $line .= count($schema['enum']) > self::LONG_ENUM && in_array($parameter['name'], $this->variableNames, true)
                ? ' Values: see Variables.'
                : ' One of: '.implode(', ', array_map(fn ($value) => "`{$value}`", $schema['enum'])).'.';
        }
        if (isset($parameter['example'])) {
            $line .= ' Example: `'.(is_scalar($parameter['example']) ? $parameter['example'] : json_encode($parameter['example'])).'`.';
        }

        return $line;
    }

    /**
     * A schema's fields as a nested list.
     *
     * @param  array<string, mixed>  $schema
     * @return array<int, string>
     */
    private function fields(array $schema, int $depth = 0): array
    {
        while ($this->isList($schema)) {
            $schema = $schema['items'] ?? [];
        }

        // Siblings holding the same object are written as one line: every hero, every map
        $groups = [];
        foreach ($schema['properties'] ?? [] as $name => $field) {
            $shape = $this->shape($field);
            $groups[$shape === null ? 'field:'.$name : 'shape:'.$shape.($field['description'] ?? '')][] = (string) $name;
        }

        $lines = [];
        foreach ($groups as $names) {
            $field = $schema['properties'][$names[0]];
            $label = implode(', ', array_map(fn (string $name) => "`{$name}`", array_slice($names, 0, self::MAX_NAMED_SIBLINGS)));
            if (count($names) > self::MAX_NAMED_SIBLINGS) {
                $label = 'one entry per key, such as '.implode(', ', array_map(fn (string $name) => "`{$name}`", array_slice($names, 0, 3)));
            }

            $type = $this->isList($field) ? 'list of '.$this->type($field['items'] ?? []) : $this->type($field);
            $type .= isset($field['enum']) ? ': '.implode(', ', $field['enum']) : '';
            $description = isset($field['description']) ? ": {$field['description']}" : '';

            $lines[] = str_repeat('  ', $depth)."- {$label} ({$type}){$description}";
            array_push($lines, ...$this->fields($field, $depth + 1));
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $schema */
    private function isList(array $schema): bool
    {
        return in_array('array', (array) ($schema['type'] ?? []), true);
    }

    /**
     * `type` is a list when a field can be null: ["string", "null"].
     *
     * @param  array<string, mixed>  $schema
     */
    private function type(array $schema): string
    {
        return implode(' or ', (array) ($schema['type'] ?? 'any'));
    }

    /**
     * What an object field holds, for telling same-shaped siblings apart from different ones. Null for plain values.
     *
     * @param  array<string, mixed>  $field
     */
    private function shape(array $field): ?string
    {
        $prefix = '';
        while ($this->isList($field)) {
            $field = $field['items'] ?? [];
            $prefix .= '[]';
        }

        if (empty($field['properties'])) {
            return null;
        }

        $names = array_keys($field['properties']);
        sort($names);

        return $prefix.implode(',', $names);
    }

    /** @return array<string, string> */
    private function standardErrors(): array
    {
        $counts = [];
        foreach ($this->operations() as $operation) {
            foreach ($operation['responses'] ?? [] as $status => $response) {
                if ((int) $status >= 400) {
                    $description = $response['description'] ?? '';
                    $counts[$status][$description] = ($counts[$status][$description] ?? 0) + 1;
                }
            }
        }
        ksort($counts);

        $standard = [];
        foreach ($counts as $status => $descriptions) {
            arsort($descriptions);
            // A status only one endpoint answers belongs with that endpoint
            if (reset($descriptions) > 1) {
                $standard[$status] = (string) array_key_first($descriptions);
            }
        }

        return $standard;
    }

    /** @return array<int, array<string, mixed>> */
    private function sharedParameters(): array
    {
        $found = [];
        foreach ($this->operations() as $operation) {
            foreach ($operation['parameters'] ?? [] as $parameter) {
                if (in_array($parameter['name'], self::SHARED_PARAMETERS, true)) {
                    $found[$parameter['name']] ??= $parameter;
                }
            }
        }

        return array_values($found);
    }

    /** @return array<int, array<string, mixed>> */
    private function operations(): array
    {
        return array_merge(...array_map('array_values', array_values($this->spec['paths'])));
    }

    private function baseUrl(): string
    {
        return rtrim($this->spec['servers'][0]['url'] ?? '', '/');
    }
}
