<!-- Báo cáo nghiệm thu Increment 4B R4 -->
# Increment 4B R4 — Báo cáo test-only closure

**Ngày:** 2026-11-30  
**Phạm vi:** 4B4-1 và 4B4-2. Chỉ sửa `tests/Unit/Increment4BTest.php`; không sửa `src/` hoặc `myseoforall.php`.

## Thay đổi test

Bổ sung các assertion cho HTTP 401 và `-32002` (thiếu header, sai token, thiếu `token_hash`, token cũ sau rotate), HTTP 403 và `-32003` cho draft, search ẩn draft, JSON-RPC parse `-32700` và unknown method `-32601`, composition root thật của `Plugin` với bảy tool và hook `rest_api_init`, các filter section/object type/document ID, các khóa phân tích `word_count`/ `element_count`, và loại trừ `privacy_status=blocked` qua outline/elements/search.

Fixture vẫn offline 100%, không network/DNS và không MySQL thật.

## Verification

| Kiểm tra | Kết quả | VERIFY-RUN |
|---|---|---|
| `php -l tests/Unit/Increment4BTest.php` | PASS, exit 0 | `VERIFY-RUN-55737606-7a28-4f3f-b4b0-0c85b1bc4939` |
| `php vendor/bin/phpunit tests/Unit/Increment4BTest.php` | PASS, exit 0 | `VERIFY-RUN-722b6c4d-ed98-4783-9aaf-ceb5c3a76d48` |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | PASS, exit 0 | `VERIFY-RUN-a8736a15-0a20-4d9d-8705-46b1dcac6868` |

Verbose `run_command`:

- Focused: **12 tests, 60 assertions, 0 skipped, 0 failures, 0 errors**, exit 0.
- Full Unit: **145 tests, 2048 assertions, 1 skipped, 0 failures, 0 errors**, exit 0.
- Skip duy nhất: `IncrementGTest::testEmptyEnvironmentCredentialDoesNotFallbackToDatabase`, do PHP runtime không cho environment mutation.

## SHA-256

| File | SHA-256 |
|---|---|
| `tests/Unit/Increment4BTest.php` | `sha256:7a364f2c4cfbc7490a35fbd20b53bb0fdd0b011ba0aa3800169aa7227f1e7996` |
| `src/MCP/McpRpcException.php` | `sha256:59cc3ed0d34c09263d119ea9b5cfdedf38057daef9845f12e27d06b50bf7025a` |
| `src/MCP/McpTools.php` | `sha256:2e25b069b304679988a751f13f347ddeb8cb7d418e0ced5f314c38f9971e3ae1` |
| `src/Index/ContentIndexRepository.php` | `sha256:8478a07a50c41393b4dbe3cbc2fbf337a908e97fdb102ea153b35009a7fbf61f` |
| `src/Core/Plugin.php` | `sha256:de328afa04c7760661f175e06f2257c1720934f63329ed77b5c9b976c292a3d1` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

Production SHA-256 không đổi so với R3; `myseoforall.php` giữ nguyên.
