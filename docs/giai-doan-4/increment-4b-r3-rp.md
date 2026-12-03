<!-- Báo cáo nghiệm thu Increment 4B R3 -->
# Increment 4B R3 — Báo cáo thực hiện

**Ngày:** 2026-11-29  
**Phạm vi:** 4B3-1, 4B3-2, 4B3-3  
**Bất biến:** `myseoforall.php` không sửa; SHA-256 giữ nguyên `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`.

## 4B3-1 — Production

- `src/MCP/McpRpcException.php`: chuẩn hóa trực tiếp `$this->rpcCode` về allowlist, mã ngoài allowlist thành `-32602`.
- `src/MCP/McpTools.php`: kiểm tra chặt `document_id`, `element_types`, truyền `include_blocked=false`, và lọc taxonomy phòng vệ.
- `src/Index/ContentIndexRepository.php`: nhánh in-memory lọc `element_type`, `line_start`, `line_end`; nhánh wpdb search hỗ trợ JOIN taxonomy; sửa map ID.
- `src/Core/Plugin.php`: MCP tools và ContentIndexModule dùng cùng một `ContentIndexRepository` instance.

## 4B3-2 — Tests

`tests/Unit/Increment4BTest.php` hiện có 8 tests / 41 assertions, chạy offline với repository in-memory và thực thi đủ bảy MCP tools. Các nhóm được bao phủ: disabled/spy, Bearer array và unauthorized, rotate hash-only + autoload false + revoke, private/draft, invalid params, initialize/notification/tools-list, tool execution, privacy blocked, repository filters, exception redaction và health non-regression.

## 4B3-3 — Verification

| Kiểm tra | Kết quả | VERIFY-RUN |
|---|---|---|
| `php -l src/MCP/McpRpcException.php` | PASS, exit 0 | `VERIFY-RUN-bb2bae84-a9dc-481f-8c27-0a25ea6bceaa` |
| `php -l src/MCP/McpTools.php` | PASS, exit 0 | `VERIFY-RUN-071ba842-9918-415f-9602-0c45ec67bf09` |
| `php -l src/Index/ContentIndexRepository.php` | PASS, exit 0 | `VERIFY-RUN-485ba35a-9250-44e3-9e93-6da4d97e6a73` |
| `php -l src/Core/Plugin.php` | PASS, exit 0 | `VERIFY-RUN-3ad435e2-1c12-465c-a7e5-77cdd7265948` |
| `php -l tests/Unit/Increment4BTest.php` | PASS, exit 0 | `VERIFY-RUN-dc18d34a-cd3f-4d9d-bcb3-684d661898da` |
| `php vendor/bin/phpunit tests/Unit/Increment4BTest.php` | PASS, 8 tests / 41 assertions | `VERIFY-RUN-ede74da6-6f39-49b9-aff8-2cbc5508bd36` |
| `php vendor/bin/phpunit tests/Unit/Increment4ATest.php` | PASS | `VERIFY-RUN-e7e18ac2-e6db-4c8e-adbc-0d1fc1c5754b` |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | PASS, 141 tests / 2029 assertions / 1 skipped / 0 failures / 0 errors | `VERIFY-RUN-8b7549d8-c2aa-4a31-94e0-c5c8b3fe9502` |

Verbose `run_command` xác nhận focused: **8 tests, 41 assertions, 0 skipped, 0 failures, 0 errors**; full Unit: **141 tests, 2029 assertions, 1 skipped, 0 failures, 0 errors**; cả hai exit code 0. Skip duy nhất là fixture môi trường của IncrementG vì PHP runtime không cho mutation environment.

## SHA-256 mới

| File | SHA-256 |
|---|---|
| `src/MCP/McpRpcException.php` | `sha256:59cc3ed0d34c09263d119ea9b5cfdedf38057da9845f12e27d06b50bf7025a` |
| `src/MCP/McpTools.php` | `sha256:2e25b069b304679988a751f13f347ddeb8cb7d418e0ced5f314c38f9971e3ae1` |
| `src/Index/ContentIndexRepository.php` | `sha256:8478a07a50c41393b4dbe3cbc2fbf337a908e97fdb102ea153b35009a7fbf61f` |
| `src/Core/Plugin.php` | `sha256:de328afa04c7760661f175e06f2257c1720934f63329ed77b5c9b976c292a3d1` |
| `tests/Unit/Increment4BTest.php` | `sha256:2d64896761478d5638c1964f9a20f91dbf4ccf0a2092053f434314e8ba2eefcf` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

Các fixture không gọi network/DNS và không dùng MySQL thật.
