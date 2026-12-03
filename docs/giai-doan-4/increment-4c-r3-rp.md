# Increment 4C R3 — Báo cáo

Ngày: 2026-11-30

Đã hoàn tất 4C3-1..4C3-5:

- CLI dùng file descriptor trực tiếp cho log, detached child không giữ pipe của tiến trình cha, lock chỉ bị xóa khi lock đã được acquire, runtime mặc định nằm ngoài webroot.
- Admin UI thống nhất query keys `myseo_mcp_status`/`myseo_mcp_code`; kết quả Test kết nối được lưu transient 60 giây, hiển thị riêng MCP/Node và xóa sau render.
- Editor metabox luôn giữ Preview/Apply script khi Agent SSE bị ẩn; Agent controls chỉ hiện khi đủ quyền và bật MCP/Node.
- SSE fixture dùng schema `myseo.ai.response.v1`, validator thật, kiểm thử thêm các mã lỗi đóng cho quyền, nonce, trạng thái tắt, post ID và task.
- Không sửa `myseoforall.php`; SHA-256 vẫn `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`.
- `agent-service/` chỉ chứa `index.php`, `package.json`, `server.mjs`; `bin/` chỉ chứa `index.php`, `myseo-agent`; không có .htaccess/.env/PID/lock/log.

## Verification

| Kiểm tra | Kết quả | VERIFY-RUN |
|---|---|---|
| `php -l src/Admin/AdminModule.php` | PASS, exit 0 | `VERIFY-RUN-cf14a8ab-10d0-49de-adcf-074c4749ca6d` |
| `php -l src/SEO/Runtime/EditorPreviewController.php` | PASS, exit 0 | `VERIFY-RUN-e35ac663-f4b7-4f31-be75-fb773632f108` |
| `php -l src/MCP/AgentStreamController.php` | PASS, exit 0 | `VERIFY-RUN-67e9674e-e0a2-46a9-acae-eabefac9863b` |
| `php -l tests/Unit/Increment4CTest.php` | PASS, exit 0 | `VERIFY-RUN-87a2a4e8-b0bc-47d6-aa12-159a9f701afe` |
| `node --check agent-service/server.mjs` | PASS, exit 0 | run_command exit 0 |
| `node --check bin/myseo-agent` | PASS, exit 0 | run_command exit 0 |
| `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` | PASS, exit 0 | `VERIFY-RUN-0c91f424-3205-4cab-8e9e-15b38d890128` |
| `php vendor/bin/phpunit tests/Unit/Increment3ATest.php` | PASS, exit 0 | `VERIFY-RUN-099dcd80-af1d-45c8-8dd2-2be64ec43110` |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | PASS, exit 0 | `VERIFY-RUN-85f17887-5ea0-4915-b20a-1f6136c60f02` |

Verbose focused 4C: **5 tests / 19 assertions / 0 skipped / 0 failures / 0 errors**.

Verbose full Unit: **150 tests / 2067 assertions / 1 skipped / 0 failures / 0 errors**. Skip là `IncrementGTest::testEmptyEnvironmentCredentialDoesNotFallbackToDatabase` vì runtime không cho phép mutation environment.

## SHA-256

| Path | SHA-256 |
|---|---|
| myseoforall.php | sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d |
| agent-service/server.mjs | sha256:0f1e1be4705adec5d89440cde6237daf9076bebbd7fe4d9b0eb89e1a8d57852f |
| bin/myseo-agent | sha256:fb60c183319fcf24e811b3c60321f4edda98f6244288f3eca9060b37db5eac15 |
| src/Admin/AdminModule.php | sha256:5fa36a2239d41e20eaa40bc728caab6c19edba69aa7616b4b381aeaa55cd7e39 |
| src/SEO/Runtime/EditorPreviewController.php | sha256:50b8825d3d68fd006c2eff43d4bfb979c67dbc95da91504322023fe5af1bebe0 |
| src/MCP/AgentStreamController.php | sha256:5a8245172c4634a55c98f0ee1dc173d283f5ed6596f5f62aec31340375e88c26 |
| tests/Unit/Increment4CTest.php | sha256:227f04fdfb26b83b98e433186059411d67cf9c6ab94b2d92b306829029fa9cf5 |
