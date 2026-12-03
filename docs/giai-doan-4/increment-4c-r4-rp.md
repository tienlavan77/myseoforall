# Increment 4C R4 — Báo cáo điều phối

Ngày: 2026-11-30

## Kết luận

**CHƯA nghiệm thu Increment 4C R4.** Báo cáo này được tạo để AM hướng dẫn vòng sửa tiếp theo. Không ghi PASS khi phần JavaScript SSE nhúng trong nowdoc chưa được kiểm tra độc lập.

## Đã đối chiếu

Đã đọc yêu cầu tại `docs/giai-doan-4/increment-4c-r4.md` và đối chiếu working tree. Các thay đổi R4 hiện có:

- `src/MCP/AgentStreamController.php`: `handleWordPressRequest()` gọi `wp_die()` sau live stream; PHP syntax chưa được kiểm tra lại sau thay đổi này.
- `src/SEO/Runtime/EditorPreviewController.php`: đã thêm constructor seam `agentAllowedResolver`, giữ gate runtime manage_options + MCP + Node Agent, và bắt đầu nối kết quả Agent vào Compare Card.
- SSE parser trong nowdoc vẫn hỏng: dòng xử lý `buffer.split` và dòng `events.forEach` còn đoạn trùng/escape dư do các lần chỉnh sửa trước. PHP có thể parse vì đây là chuỗi nowdoc, nhưng JavaScript phát ra chưa thể xem là hợp lệ.
- Chưa có test R4 mới trong `tests/Unit/Increment4CTest.php`.

## Blocker cần AM hướng dẫn

1. **Sửa lại toàn bộ đoạn SSE nowdoc trong `EditorPreviewController::renderMetabox()` bằng một lần thay thế có phạm vi rõ ràng.** Đoạn cần giữ chỉ gồm:
   - `buffer.split('\\n\\n')`;
   - regex event/data dùng `\\s` và `\\n`;
   - xử lý `status`, `tool_call`, `delta` bằng `textContent`;
   - xử lý `result` bằng JSON schema đóng rồi dựng Compare Card bằng DOM API.
   Không nối thêm đoạn parser cũ vào cùng dòng.
2. **Kiểm tra output HTML thực tế**, trích phần `<script>` và chạy `node --check`; `php -l` một mình không chứng minh JavaScript nowdoc hợp lệ.
3. **Bổ sung test R4** cho agent hidden/visible seam, ReadableStream, AbortController, newline SSE thật, result hợp lệ/invalid, không dùng `.innerHTML`, và Compare Card.
4. **Bổ sung test AgentStreamController** cho ba SSE headers, redaction secret thật, schema result sai, stream failure, và `wp_die()` chỉ ở đường WordPress.
5. Chỉ sau khi sửa xong mới chạy focused 4C, focused 3A, full Unit và ghi VERIFY-RUN/SHA mới.

## Verification hiện tại

| Kiểm tra | Kết quả |
|---|---|
| `php -l src/SEO/Runtime/EditorPreviewController.php` | PASS — VERIFY-RUN-5e4cb6f3-6b44-42cb-99d0-78b1f5d682fa |
| JavaScript SSE output / `node --check` | CHƯA chạy — blocker |
| `tests/Unit/Increment4CTest.php` R4 | CHƯA chạy |
| focused 4C, focused 3A, full Unit | CHƯA chạy cho working tree hiện tại |

## SHA-256 working tree

| Path | SHA-256 |
|---|---|
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |
| `src/SEO/Runtime/EditorPreviewController.php` | `sha256:ab43512bbd75882534a108dd2098e4b249f5d447860bb4f23d01674177fd9158` |
| `src/MCP/AgentStreamController.php` | `sha256:f17670def13f7a4b5e2a6dfdca90040a6001e2e458a6200591b529edd1324bb3` |
| `src/Core/Plugin.php` | `sha256:458cad176b7331dd54a87b3018af70ea387dea6939d342b9ecada4bc6a49d258` |
| `tests/Unit/Increment4CTest.php` | `sha256:227f04fdfb26b83b98e433186059411d67cf9c6ab94b2d92b306829029fa9cf5` |

## Phạm vi và rủi ro

Không sửa `myseoforall.php`. Không tạo `.htaccess`, `.env`, PID, lock hoặc log trong `agent-service/` hay `bin/`.

AM cần chuyển báo cáo này cho coder/reviewer để sửa riêng đoạn nowdoc SSE trước khi tiếp tục mở rộng test và verification.
