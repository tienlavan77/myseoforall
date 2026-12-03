# Increment 4C — R12: Báo cáo đối chiếu Settings → Runtime → MCP/Node Agent

**Ngày:** 2026-12-01  
**Đặc tả:** [increment-4c-r12.md](increment-4c-r12.md)  
**Báo cáo R11:** [increment-4c-r11-rp.md](increment-4c-r11-rp.md)  
**Revision verification:** 6638d52b31bd665e22d83a583f3fb6fd81c541f8  
**Trạng thái:** **CHƯA NGHIỆM THU / CHƯA ACCEPTED**

## 1. Kết luận

R12 chưa đóng các blocker của R11. Source hiện tại chưa có Runtime Configuration Bridge nối AI Settings/MCP Settings vào environment khi spawn Node; Plugin chưa truyền MCP connection probe vào AdminModule; AgentStreamController vẫn nhận fake HTTP closure trong composition root; Node health chưa đánh giá readiness contract; và server Node chưa yêu cầu model/API credential đầy đủ.

Focused Increment 4C vẫn PASS nhưng chỉ chứng minh các seam offline/lifecycle/SSE cũ, không chứng minh các acceptance mới của R12.

## 2. Evidence source

| File | SHA-256 | Đối chiếu R12 |
|---|---|---|
| src/Core/Plugin.php | sha256:458cad176b7331dd54a87b3018af70ea387dea6939d342b9ecada4bc6a49d258 | Dòng compose truyền `null` vào tham số mcpConnectionProbe của AdminModule; AgentStreamController nhận closure `static function (array $payload): ?string { return null; }` thay vì runtime HTTP seam. |
| src/Admin/AdminModule.php | sha256:5fa36a2239d41e20eaa40bc728caab6c19edba69aa7616b4b381aeaa55cd7e39 | Enable chỉ start + Node health rồi bật cờ; không kiểm tra AI readiness hoặc MCP initialize. `test_connection` dùng probe tùy chọn và không tự gửi initialize. |
| src/MCP/NodeProcessManager.php | sha256:fd758dcf4e40d78647c95f8ce68757008da7567c4ea7347e75ab174eff53a35b | Constructor chưa nhận runtime env resolver; `environment()` chỉ đọc getenv hiện có, chưa dựng env từ repositories; health chưa kiểm tra `ready`/mã lỗi R12. |
| agent-service/server.mjs | sha256:0f1e1be4705adec5d89440cde6237daf9076bebbd7fe4d9b0eb89e1a8d57852f | `ready()` chỉ kiểm tra SDK, base URL, MCP URL và MCP token; thiếu API key/model. `sdkOptions()` chưa truyền model. |
| tests/Unit/Increment4CTest.php | sha256:d55f2aa858ee161851984267963caae179603755b73b55b6368668ee789d56dd | Có 7 test methods cho lifecycle/SSE/redaction; chưa có save-to-runtime, readiness fail-closed, MCP initialize, rollback hoặc composition regression R12. |
| tests/Unit/RuntimeCompositionTest.php | sha256:4a78f13eda5ab2d87ea12fa63f8fe98bb35d940d37a607e2f2ff9c640d734cf4 | Có composition coverage hiện hữu nhưng chưa kiểm tra các wiring mới bắt buộc của R12. |
| myseoforall.php | sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d | Entrypoint giữ nguyên. |

## 3. Verification đã chạy

| Check | Kết quả | Receipt |
|---|---|---|
| php vendor/bin/phpunit tests/Unit/Increment4CTest.php | PASS, exit 0 | VERIFY-RUN-37a5f68e-49a8-4d57-8670-102f74f65d35 |

Receipt chạy trên revision 6638d52b31bd665e22d83a583f3fb6fd81c541f8. Chưa có receipt R12 cho PHP lint toàn bộ file sửa, Node `--check`, RuntimeCompositionTest, full Unit sau thay đổi R12, MCP initialize thực tế hoặc Node /health với runtime configuration bridge.

## 4. Ma trận acceptance R12

| Tiêu chí | Kết quả | Bằng chứng / blocker |
|---|---|---|
| Save-to-runtime tạo đủ env AI/MCP | **CHƯA ĐẠT** | Không có bridge; NodeProcessManager chỉ đọc env của process PHP. |
| MCP URL/token/internal token tự quản lý | **CHƯA ĐẠT** | Chưa thấy code suy ra URL từ `home_url()` hoặc cấp runtime secrets khi enable; repository hiện chỉ giữ token hash. |
| Readiness fail-closed | **CHƯA ĐẠT** | Node `ready()` thiếu model/API key; health không map các mã `missing_gateway_url`, `missing_model`, `missing_credential`, `missing_mcp_token`. |
| Enable + rollback sau start, Node health, MCP initialize | **CHƯA ĐẠT** | Enable không gọi MCP initialize, không kiểm tra AI readiness; persistence failure không có rollback đầy đủ. |
| Independent MCP/Node probes | **CHƯA ĐẠT** | Admin probe không được inject từ Plugin; mặc định luôn unavailable. |
| Composition runtime stream | **CHƯA ĐẠT** | Plugin truyền fake HTTP closure khiến AgentStreamController không dùng đường streamLive runtime. |
| Secret/runtime directory guardrails | **CHƯA ĐẠT** | Chưa có evidence R12 về runtime dir 0700/0600, secret được bridge an toàn, hoặc absence matrix trên revision này. |
| Entrypoint bất biến | **ĐẠT** | SHA myseoforall.php khớp SHA yêu cầu. |

## 5. Blocker trước ACCEPTED

1. Implement Runtime Configuration Bridge cho AI/MCP settings, site URL, MCP token và internal token; không truyền secret qua argv hoặc webroot.
2. Nối bridge vào NodeProcessManager và health readiness; cập nhật server Node để yêu cầu model/API key và trả reason đóng.
3. Nối MCP initialize probe thật vào Plugin/AdminModule; sửa composition AgentStreamController để runtime dùng streamLive.
4. Bổ sung focused tests cho save-to-runtime, token retention/redaction, URL derivation, fail-closed readiness, enable rollback, independent probes và composition.
5. Chạy đầy đủ verification R12 trên cùng revision và ghi test counts/assertions/skipped/failures/errors, receipt IDs, SHA mới, runtime directory và artifact guardrails.

**Kết luận:** R12 hiện **CHƯA NGHIỆM THU**. Full hoặc focused Unit PASS hiện tại không đủ để chuyển R12 sang PASS/ACCEPTED.
