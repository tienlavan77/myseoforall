# Increment 4C — R17 report

**Status:** CHƯA ĐẠT — đã audit yêu cầu R17 và code hiện tại; chưa triển khai patch.

## Phạm vi và nguyên nhân

R17 yêu cầu sửa lỗi PHP-FPM với `clear_env = yes`, trong đó `PATH` có thể rỗng hoặc thiếu thư mục chứa Node.js. Khi đó `NodeProcessManager` có thể trả `node_missing` dù Node tồn tại tại `/usr/local/bin/node`, và child process dùng shebang `#!/usr/bin/env node` cũng không khởi động được.

## Đối chiếu code hiện tại

| File | SHA-256 | Kết quả |
|---|---|---|
| `src/MCP/NodeProcessManager.php` | `sha256:e571e8d227f232cb667238f64248bfb29a37069c58dcbc8087b0348d16169647` | Chưa có `resolveNodeBinary()`; `reason()` chỉ dò `MYSEO_NODE_BINARY` và `PATH`; `environment()` không ghép fallback PATH; `execute()` vẫn chạy trực tiếp `commandPath()`. |
| `tests/Unit/Increment4CTest.php` | `sha256:84ff3edcb9c1ee616482eb3d6d4f0e97704773c285075bf052467cbbb8c57cdf` | Chưa có test cho PATH rỗng, fallback Node binary, environment propagation hoặc binary không executable. |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` | Giữ nguyên; R17 cấm sửa file này. |

## Khoảng trống bắt buộc

1. Thêm `resolveNodeBinary(): ?string` với thứ tự:
   `MYSEO_NODE_BINARY` hợp lệ → các thư mục trong `PATH` → `/usr/local/bin`, `/usr/bin`, `/bin`.
2. Cho phép seam resolver tùy chọn để test deterministic mà vẫn backward-compatible.
3. Cập nhật `reason()` để chỉ trả `node_missing` khi resolver trả `null`.
4. Cập nhật `environment()` để giữ runtime env, ghép PATH không trùng, thêm thư mục Node và đặt `MYSEO_NODE_BINARY` đã resolve.
5. Cập nhật `execute()` để gọi binary Node đã resolve, không phụ thuộc shebang và không truyền secret qua argv.
6. Bổ sung test offline cho:
   - PATH rỗng nhưng fallback directory hoặc binary override khả dụng;
   - PATH/runtime env được giữ và secret không xuất hiện trong argv;
   - binary override không tồn tại hoặc không executable trả `node_missing`;
   - hồi quy toàn bộ test R16.

## Verification

Chưa chạy verification R17 vì implementation chưa được thực hiện. Các lệnh bắt buộc sau khi patch gồm:

- `php -l src/MCP/NodeProcessManager.php`
- `php -l tests/Unit/Increment4CTest.php`
- `node --check agent-service/server.mjs`
- `php vendor/bin/phpunit tests/Unit/Increment4CTest.php`
- `php vendor/bin/phpunit tests/Unit/RuntimeCompositionTest.php`
- `php vendor/bin/phpunit tests/Unit/Increment3CTest.php`
- `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit`

Không có VERIFY-RUN receipt nào được gán cho R17 implementation trong báo cáo này.

## Guardrails

- Không sửa `myseoforall.php`.
- Không yêu cầu thay đổi PHP-FPM `www.conf` hoặc tạo `.env`.
- Không dùng `shell_exec`.
- Không truyền secret qua argv.
- Không mở rộng sang 4D hoặc 4E.
- Chưa có implementation nên chưa thể xác nhận absence matrix mới trong `agent-service/` và `bin/`.
