<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function document(): array
    {
        return $this->getJson('/docs/api.json')->assertOk()->json();
    }

    public function test_anyone_can_open_the_reference_and_its_document(): void
    {
        $this->get('/docs/api')->assertOk();

        $document = $this->document();
        $this->assertSame('Calling platform API', $document['info']['title']);
        $this->assertStringContainsString('Authorization: Bearer', $document['info']['description']);
        $this->assertStringContainsString('/api/v1', $document['servers'][0]['url']);
    }

    public function test_every_api_route_is_in_the_reference_with_a_plain_summary(): void
    {
        $paths = $this->document()['paths'];

        $served = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/v1/'));
        $this->assertGreaterThan(40, $served->count());

        foreach ($served as $route) {
            // The reference calls the workspace "workspace", as the introduction does.
            $path = str_replace('{current_team}', '{workspace}', '/'.substr($route->uri(), strlen('api/v1/')));
            // PATCH is the same change as PUT on a resource route, and HEAD is GET without a body.
            foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
                $operation = $paths[$path][strtolower($method)] ?? null;

                $this->assertNotNull($operation, "{$method} {$path} is served but missing from the reference.");
                $this->assertNotEmpty($operation['summary'] ?? null, "{$method} {$path} has no summary.");
                $this->assertNotEmpty($operation['tags'] ?? null, "{$method} {$path} is not in a group.");
            }
        }
    }

    public function test_the_workspace_is_named_the_same_everywhere_and_explained(): void
    {
        $document = $this->document();

        $this->assertStringNotContainsString('current_team', json_encode($document));
        $parameters = $document['paths']['/workspaces/{workspace}/contacts']['get']['parameters'];
        $this->assertSame('workspace', $parameters[0]['name']);
        $this->assertStringContainsString('slug', $parameters[0]['description']);
    }

    public function test_only_sign_in_routes_are_open_and_the_rest_ask_for_a_token(): void
    {
        $document = $this->document();
        $this->assertSame('bearer', $document['components']['securitySchemes']['http']['scheme']);

        $open = ['/auth/register', '/auth/login', '/auth/forgot-password'];
        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $operation) {
                $isOpen = ($operation['security'] ?? null) === [];

                $this->assertSame(in_array($path, $open, true), $isOpen, "{$path} has the wrong security.");
            }
        }
    }

    public function test_the_groups_describe_themselves(): void
    {
        $tags = collect($this->document()['tags'])->keyBy('name');

        foreach (['Authentication', 'Workspace', 'Agents', 'Test calls', 'Contacts', 'Campaigns', 'Calls', 'Appointments', 'Phone numbers'] as $group) {
            $this->assertTrue($tags->has($group), "{$group} is missing.");
        }
    }
}
