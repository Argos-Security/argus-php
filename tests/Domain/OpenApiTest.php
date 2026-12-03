<?php

namespace Argos\Tests\Domain;

use Argos\Domain\Validation\OpenApiSpec;
use Argos\Domain\Validation\OpenApiValidator;
use PHPUnit\Framework\TestCase;

class OpenApiTest extends TestCase
{
    private function spec(): OpenApiSpec
    {
        return OpenApiSpec::parse(json_encode([
            'components' => [
                'schemas' => [
                    'Todo' => [
                        'type' => 'object',
                        'required' => ['text'],
                        'properties' => ['text' => ['type' => 'string']],
                    ],
                ],
            ],
            'paths' => [
                '/api/todos' => [
                    'post' => [
                        'parameters' => [['in' => 'query', 'name' => 'cursor', 'required' => true]],
                        'requestBody' => [
                            'content' => [
                                'application/json' => ['schema' => ['$ref' => '#/components/schemas/Todo']],
                            ],
                        ],
                    ],
                    'get' => [],
                ],
                '/api/todos/{id}' => ['get' => []],
            ],
        ]));
    }

    public function testParseRejectsEmptyAndInvalid(): void
    {
        $this->assertNull(OpenApiSpec::parse(null));
        $this->assertNull(OpenApiSpec::parse(''));
        $this->assertNull(OpenApiSpec::parse('not json'));
        $this->assertNull(OpenApiSpec::parse('null'));
    }

    public function testParseCountsPaths(): void
    {
        $spec = $this->spec();
        $this->assertNotNull($spec);
        $this->assertSame(2, $spec->pathCount());
    }

    public function testResolveRef(): void
    {
        $spec = $this->spec();
        $this->assertSame(
            ['type' => 'object', 'required' => ['text'], 'properties' => ['text' => ['type' => 'string']]],
            $spec->resolveRef('#/components/schemas/Todo')
        );
        $this->assertNull($spec->resolveRef('#/components/schemas/Nope'));
        $this->assertNull($spec->resolveRef('https://example.test/schema'));
    }

    public function testUnknownRoute(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'GET', '/nope');
        $this->assertFalse($result['valid']);
        $this->assertFalse($result['route_matched']);
        $this->assertSame('UNKNOWN_ROUTE', $result['violations'][0]['type']);
        $this->assertSame(80, $result['violations'][0]['severity']);
    }

    public function testTemplateMatching(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'GET', '/api/todos/42');
        $this->assertTrue($result['valid']);
        $this->assertSame('/api/todos/{id}', $result['matched_path']);
    }

    public function testMethodNotAllowed(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'DELETE', '/api/todos');
        $this->assertSame('UNKNOWN_ROUTE', $result['violations'][0]['type']);
    }

    public function testMissingRequiredQueryParam(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'POST', '/api/todos', [], [], '{"text":"x"}');
        $this->assertSame('MISSING_PARAM', $result['violations'][0]['type']);
        $this->assertSame(60, $result['violations'][0]['severity']);

        $ok = OpenApiValidator::validate($this->spec(), 'POST', '/api/todos', [], ['cursor' => 'c'], '{"text":"x"}');
        $this->assertTrue($ok['valid']);
    }

    public function testMissingRequiredBodyField(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'POST', '/api/todos', [], ['cursor' => 'c'], '{}');
        $this->assertSame('INVALID_BODY', $result['violations'][0]['type']);
        $this->assertSame('text', $result['violations'][0]['field']);
    }

    public function testTypeMismatch(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'POST', '/api/todos', [], ['cursor' => 'c'], '{"text":42}');
        $this->assertSame('TYPE_MISMATCH', $result['violations'][0]['type']);
        $this->assertSame(30, $result['violations'][0]['severity']);
    }

    public function testInvalidJsonBody(): void
    {
        $result = OpenApiValidator::validate($this->spec(), 'POST', '/api/todos', [], ['cursor' => 'c'], '{oops');
        $this->assertFalse($result['valid']);
    }
}
