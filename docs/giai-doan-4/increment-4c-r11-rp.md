# Increment 4C — R11: Báo cáo đối chiếu Settings/MCP/Node Agent

**Ngày:** 2026-12-01  
**Đặc tả:** [increment-4c-r11.md](increment-4c-r11.md)  
**Revision verification:** 6638d52b31bd665e22d83a583f3fb6fd81c541f8  
**Trạng thái:** **CHƯA NGHIỆM THU / CHƯA ACCEPTED**

## 1. Kết luận

R11 chưa đạt điều kiện nghiệm thu. Các thành phần Settings, MCP và Node Agent đã được compose, lifecycle có kiểm tra /health, token MCP được lưu dạng hash, và bộ Unit hiện hành PASS. Tuy nhiên wiring end-to-end mà R11 yêu cầu vẫn thiếu: AI Settings chưa được dựng thành runtime environment khi spawn Node, enable chưa kiểm tra gateway/model/credential readiness, MCP initialize chưa được gọi bởi luồng Test kết nối, và chưa có evidence runtime thật cho hai probe dùng cùng cấu hình đã lưu.

Diagnostic SUMMARY=PASS chỉ chứng minh lifecycle CLI/dependencies; không chứng minh readiness của WordPress/PHP-FPM, gateway, MCP handshake hoặc Node health theo R11.

## 2. Evidence hiện có

| Thành phần | SHA-256 | Quan sát |
|---|---|---|
| src/Admin/AdminModule.php | sha256:5fa36a2239d41e20eaa40bc728caab6c19edba69aa7616b4b381aeaa55cd7e39 | handleMcpAction() start rồi gọi Node health; test_connection chỉ gọi injected MCP probe và Node health, không dựng/kiểm tra AI readiness. |
| src/AI/AiSettingsRepository.php | sha256:30e37220d34cf7e3917e59d0057e2e54bed029fd7e6c6ac9e64a36b83be8952d | Save giữ credential cũ khi ô token trống và tự hạ ai_enabled nếu thiếu URL/model/credential; chưa có wiring sang Node process environment. |
| src/MCP/McpSettingsRepository.php | sha256:1eff8661cefeabcd08eae16b3d079bbe47b7b4495a2eff2fa092ac8e666bb43d | MCP/Agent disabled mặc định; token chỉ lưu SHA-256 digest; rotate trả token một lần. |
| src/MCP/NodeProcessManager.php | sha256:fd758dcf4e40d78647c95f8ce68757008da7567c4ea7347e75ab174eff53a35b | health() có loopback seam; environment() chỉ đọc các biến môi trường có sẵn, không nhận cấu hình đã lưu từ AI/MCP repositories. |
| src/Core/Plugin.php | sha256:458cad176b7331dd54a87b3018af70ea387dea6939d342b9ecada4bc6a49d258 | Compose AI repository, MCP repository, Node manager và Admin module; chưa có adapter nối settings thành runtime env/probe end-to-end. |
| tests/Unit/Increment4CTest.php | sha256:d55f2aa858ee161851984267963caae179603755b73b55b6368668ee789d56dd | 7 test methods; phủ offline lifecycle/SSE/token redaction, chưa phủ R11 save-to-runtime, rollback flags, gateway readiness hoặc MCP initialize. |
| myseoforall.php | sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d | Entrypoint không đổi trong snapshot này. |

## 3. Verification

| Check | Kết quả | Receipt |
|---|---|---|
| php vendor/bin/phpunit tests/Unit | PASS, exit 0 | VERIFY-RUN-1a26db05-2e8f-49e1-b612-96e2f5b6f75c |

Receipt trên gắn với revision 6638d52b31bd665e22d83a583f3fb6fd81c541f8. Đây là regression evidence; không thay thế các probe bắt buộc của R11. Chưa có receipt Node --check/MCP initialize/Node /health runtime thật trong báo cáo này.

## 4. Ma trận acceptance R11

| Tiêu chí | Kết quả | Bằng chứng / blocker |
|---|---|---|
| Save URL/model/token tạo runtime configuration | CHƯA ĐẠT | AI repository lưu settings nhưng NodeProcessManager chỉ đọc environment có sẵn; chưa có adapter chứng minh cùng cấu hình được truyền khi spawn. |
| Token cũ giữ khi ô trống; không lộ secret | ĐẠT MỘT PHẦN | AiSettingsRepository::save() giữ envelope cũ; UI dùng mask và test phủ redaction. Chưa có test đầy đủ HTML/response/CLI args/log cho R11. |
| MCP URL tự suy ra từ site URL | CHƯA ĐẠT | Có tên biến MYSEO_WP_MCP_URL nhưng không thấy code hiện hành tạo URL từ home_url(). |
| MCP/internal token tạo và truyền an toàn | ĐẠT MỘT PHẦN | MCP token hash-only và env key allowlist tồn tại; chưa có evidence token được tạo/truyền end-to-end, cũng chưa chứng minh runtime directory thực tế ngoài webroot với quyền 0700/0600. |
| Enable chỉ thành công sau start + health; lỗi rollback | ĐẠT MỘT PHẦN | Admin start rồi health và stop khi health lỗi; chưa kiểm tra AI readiness, MCP handshake, hoặc xác nhận rollback mọi cờ khi persistence thất bại. |
| MCP probe và Node probe độc lập | ĐẠT MỘT PHẦN | UI hiển thị hai dòng và test_connection trả hai kết quả; MCP probe là callable tùy chọn, chưa chứng minh gửi initialize Bearer token hiện hành. |
| /health fail-closed khi thiếu URL/model/credential | CHƯA ĐẠT | Node health không đọc/đánh giá AI settings; chưa có test hoặc runtime evidence cho các mã missing_gateway_url, missing_model, missing_credential. |
| Không cần .env/terminal | CHƯA ĐẠT | Luồng Admin chưa dựng environment từ settings; diagnostic vẫn là thao tác terminal độc lập. |
| Entrypoint/webroot guardrails | ĐẠT MỘT PHẦN | Entrypoint bất biến; chưa có evidence runtime directory thực tế và kiểm tra secret/artifact vận hành trên revision R11. |

## 5. Blocker trước ACCEPTED

1. Thêm adapter runtime dùng AI Settings và MCP Settings đã lưu để tạo environment khi spawn Node; không truyền secret qua argv.
2. Khi enable, validate gateway URL/model/credential, start process, gọi Node /health và MCP initialize bằng token hiện hành; mọi lỗi phải rollback flags.
3. Tạo MCP URL từ site URL và cấp internal token qua runtime boundary được kiểm soát.
4. Bổ sung focused tests cho save-to-runtime, token retention/redaction, URL derivation, health fail-closed, independent probes, rollback và no-.env flow.
5. Cấp receipt runtime đã redact cho MCP initialize, Node /health, runtime directory ngoài webroot (0700/0600), cùng PHP lint và test counts/assertions.
6. Giữ myseoforall.php bất biến và không mở rộng sang 4D/4E.

**Kết luận:** R11 hiện **CHƯA NGHIỆM THU**; không được chuyển sang PASS/ACCEPTED chỉ dựa trên SUMMARY=PASS hoặc full Unit PASS.
