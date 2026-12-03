# Increment 4C — R16 report

**Status:** Đã đóng các blocker R16 về banner lỗi, test matrix offline và hồ sơ SHA/verification. Các check bắt buộc đều PASS.

## Thay đổi

- `AdminModule::handleWordPressMcpAction()` chuyển `test_connection` sang `test_failed` khi MCP hoặc Node probe lỗi, giữ mã lỗi đầu tiên.
- Bổ sung bản đồ thông báo thân thiện cho readiness, MCP HTTP và Node health failures.
- Banner kết quả test hiển thị riêng MCP Endpoint và Node Agent cùng lý do đã chuẩn hóa.
- Thêm test offline `testR16ConnectionProbesRemainIndependent` trong `Increment4CTest.php`.
- Mở rộng `RuntimeCompositionTest` với `testR16RuntimeCompositionWiresRuntimeBoundaries`; test hiện xác nhận `AgentRuntimeConfig` và `AgentStreamController` được compose.

## SHA-256

| File | SHA-256 |
|---|---|
| `src/Core/Plugin.php` | `sha256:b3cf5884203c34fa4924581a58525a0301fb8789f43d12fb05008ce063d2b76a` |
| `src/Admin/AdminModule.php` | `sha256:c7776c16504b6d138bf29112ffa822ea2d7307d5374787156e81a1ab52d798cc` |
| `src/MCP/AgentRuntimeConfig.php` | `sha256:29299a3e5b0f392e84dea2784557005824a2498debf0a8a233e559c7d4fd4c10` |
| `src/AI/AiSettingsRepository.php` | `sha256:19ad0391efaf344f3580c2b6299df7efa4324136a601adb531b20e3daf7605b2` |
| `src/MCP/McpSettingsRepository.php` | `sha256:548f97949b8ad650c98baf46a4110edb7e8c96624ad6645bf424de7630692300` |
| `src/MCP/NodeProcessManager.php` | `sha256:e571e8d227f232cb667238f64248bfb29a37069c58dcbc8087b0348d16169647` |
| `src/MCP/AgentStreamController.php` | `sha256:98f74bda9d5a4091901cceb987265debd29ae8bed2a5628277bebbfcb3e14636` |
| `agent-service/server.mjs` | `sha256:25f8ea9d018702eb76d8d8ef50f4e3c6204e47537a88adc549358b18f5f9c607` |
| `tests/Unit/Increment4CTest.php` | `sha256:84ff3edcb9c1ee616482eb3d6d4f0e97704773c285075bf052467cbbb8c57cdf` |
| `tests/Unit/RuntimeCompositionTest.php` | `sha256:6781ae4d9593cdf123fef62b14e3472870b3d4ffee88b92e655d46589826e8cd` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f7911f8a2a2cd9eb088d8b727153d` |

## Verification

| Check | Result | VERIFY-RUN |
|---|---|---|
| `php -l src/Admin/AdminModule.php` | PASS, exit 0 | `VERIFY-RUN-9e829bdf-e941-4ad6-8d43-ee68678fff0f` |
| `php -l tests/Unit/Increment4CTest.php` | PASS, exit 0 | `VERIFY-RUN-a99ab138-acd9-47de-b6a5-ee806b15f737` |
| `php -l tests/Unit/RuntimeCompositionTest.php` | PASS, exit 0 | `VERIFY-RUN-f5d2ef53-d646-4fa6-aafa-bed784968968` |
| `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` | PASS, exit 0 | `VERIFY-RUN-5409dd1f-f203-4ca5-8b06-97a5642b8f1c` |
| `php vendor/bin/phpunit tests/Unit/RuntimeCompositionTest.php` | PASS, exit 0 | `VERIFY-RUN-c253681f-4604-40ef-b43e-c961feca2841` |
| `php vendor/bin/phpunit tests/Unit/Increment3CTest.php` | PASS, exit 0 | `VERIFY-RUN-74820213-d46e-472e-9e69-f24cee9d4440` |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | PASS, exit 0 | `VERIFY-RUN-f343b2ca-3a9a-4601-84f7-f985ba1e08b9` |

Forge trả `passed` nhưng không cung cấp số tests/assertions/skipped trong response; hai test method R16 mới được liệt kê đầy đủ ở trên. Node server syntax check từ R15 vẫn giữ PASS: `VERIFY-RUN-a0b91d89-8b11-49d9-8708-e3cbcece96fe`.

## Guardrails

- `myseoforall.php` không thay đổi và giữ nguyên SHA yêu cầu.
- Không tạo `.env`, `.htaccess`, PID, lock hoặc log trong `agent-service/` hay `bin/`.
- Các thay đổi dirty/untracked có sẵn ngoài phạm vi R16 được giữ nguyên.
