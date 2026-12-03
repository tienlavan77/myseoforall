<!-- Báo cáo nghiệm thu Increment 4C -->
# Increment 4C — Báo cáo triển khai

**Ngày:** 2026-11-30  
**Phạm vi:** 4C-1 đến 4C-4; không sửa `myseoforall.php`.

## Thay đổi

- Bổ sung Node agent service loopback với `GET /health` và `POST /agent/stream`, kiểm tra `X-MySeo-Internal-Token`, chỉ đọc secret từ environment và phát SSE đã redact.
- Bổ sung CLI `start|stop|status|logs`. PID, lock và log nằm trong `MYSEO_AGENT_RUNTIME_DIR` hoặc `/tmp/myseo-agent-<site-hash>`, không nằm trong webroot; không truyền secret qua argv.
- Bổ sung `NodeProcessManager` với allowlist lệnh, fail-closed khi thiếu `proc_open`/Node, health seam và runner seam cho test offline.
- Mở rộng `McpSettingsRepository` với `node_agent_enabled`; token chỉ lưu SHA-256 digest, mặc định MCP/Agent đều tắt.
- Nối process manager, settings và Agent SSE vào `Plugin`, đăng ký AJAX `myseo_agent_stream`, và dừng agent + khóa MCP khi deactivate.
- Mở rộng Settings admin cho Administrator, nonce, toggle MCP/Agent và token rotation; role khác bị từ chối.
- Bổ sung `AgentStreamController` với header SSE chuẩn, capability/nonce gate, allowlist task, validation kết quả qua `AiOutputValidator`, lỗi đóng và redact secret/PII.
- Thêm test offline `tests/Unit/Increment4CTest.php` và snippet Nginx phòng thủ bổ sung tại `docs/giai-doan-4/increment-4c-nginx.conf`.

Không tạo `.env`, PID, lock hoặc log trong `agent-service/` hay `bin/`.

## Verification

| Kiểm tra | Kết quả | VERIFY-RUN |
|---|---|---|
| `php -l` trên 5 PHP file 4C | PASS, exit 0 | run_command |
| `node --check agent-service/server.mjs` | PASS, exit 0 | run_command |
| `node --check bin/myseo-agent` | PASS, exit 0 | run_command |
| `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` | PASS, 3 tests / 13 assertions | `VERIFY-RUN-616c996b-ac77-46f7-ba4c-a95b1ecbc6f4` |
| `php vendor/bin/phpunit tests/Unit` | PASS, 148 tests / 2061 assertions / 1 skipped | `VERIFY-RUN-3e6fed50-ecca-46ad-b2f0-bb5e0c3c56c8` |

Skip duy nhất là kiểm thử environment mutation trong `IncrementGTest`, do PHP runtime không cho phép thay đổi environment.

## SHA-256

| File | SHA-256 |
|---|---|
| `agent-service/server.mjs` | `sha256:90929ee9ef51753cb9e320aa3f95272ee93c788b9a81e98090d3f8d67bdde974` |
| `agent-service/package.json` | `sha256:466e72ebce1315124aa87d3b5950a940156e0037558b61bb05103f8806d80d9c` |
| `bin/myseo-agent` | `sha256:fdc426735e226fa8b90f167471373ce48aed0ca4b384d1fa032b0041a6f1bcd1` |
| `src/MCP/NodeProcessManager.php` | `sha256:cb203fc4c0b5011a9c9843cac20f5ec7a8d52af0874bd8c26eaef381c2a09e9f` |
| `src/MCP/AgentStreamController.php` | `sha256:93430a3c645e0b56c171257f67a26383c2cce734ebe3fa9c253bf2f91f34b7fd` |
| `src/MCP/McpSettingsRepository.php` | `sha256:1eff8661cefeabcd08eae16b3d079bbe47b7b4495a2eff2fa092ac8e666bb43d` |
| `src/Admin/AdminModule.php` | `sha256:ab33f26be0fc8a5e7416b82d2d6b3d2bb17bf9799beffe7409210d4c3013fe6c` |
| `src/Core/Plugin.php` | `sha256:458cad176b7331dd54a87b3018af70ea387dea6939d342b9ecada4bc6a49d258` |
| `tests/Unit/Increment4CTest.php` | `sha256:5a2e7764739b99557b65506aff99e1914a1f0e359d3ab77b5eeb6567de313e14` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

