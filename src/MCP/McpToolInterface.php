<?php
/**
 * Defines the stable read-only MCP tool contract for the plugin's local protocol server.
 * Implementations expose safe metadata and execute bounded retrieval using caller authorization context.
 */
declare(strict_types=1);
namespace MySeoForAll\MCP;
interface McpToolInterface
{
    /**
     * Business purpose: identify the tool in MCP requests.
     * Technical behavior: return one exact lowercase registry key and never perform I/O.
     */
    public function name(): string;
    /**
     * Business purpose: describe the tool to clients.
     * Technical behavior: return bounded non-sensitive text for tools/list.
     */
    public function description(): string;
    /**
     * Business purpose: constrain client arguments.
     * Technical behavior: return a closed JSON Schema array with no executable values.
     */
    public function inputSchema(): array;
    /**
     * Business purpose: execute read-only retrieval.
     * Technical behavior: accept validated arguments and an authorization context, then return sanitized fields.
     */
    public function execute(array $arguments, array $authContext): array;
}
