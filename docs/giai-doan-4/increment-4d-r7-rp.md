# Increment 4D R7 — Báo cáo triển khai

## Trạng thái

R7 **BLOCKED — chưa ACCEPTED**. R7 yêu cầu sửa chính xác dòng lỗi trong `LocalSeoAnalyzer.php`, sửa escape HTML trong `EditorPreviewController.php`, bổ sung bốn test và chạy toàn bộ verification. Chưa thể hoàn tất vì nguồn analyzer đang ở trạng thái cú pháp hỏng và Forge auto-review từ chối các anchor không đủ chính xác sau các lần sửa thất bại.

## Snapshot và thay đổi

| File | SHA-256 | Kết quả |
| --- | --- | --- |
| `src/SEO/Analysis/LocalSeoAnalyzer.php` | `sha256:db7aa9b383a7df18d618b69200026b2046974e3c1d320a978a995ced4432fccc` | Vẫn parse error tại dòng 284; chưa thể sửa an toàn |
| `src/SEO/Runtime/EditorPreviewController.php` | `sha256:aee1ac6a5b21a3f062dbe70b6a22ddb184c90c8c36952563f1e6e2cd4c03547b` | Đã có mapping report/group; chuỗi HTML còn cần sửa escape theo R7 |
| `tests/Unit/Increment4DTest.php` | `sha256:aa457e4f209556b96b92549ef5d6e0c28ebc17e3bd74edbef5224078a620e68a` | Chỉ còn 4 test method hiện hữu; chưa đạt yêu cầu 8 method |
| `src/SEO/Context/SeoContext.php` | `sha256:842794971eef0f4221bbe168055743535612e6e31a96b30902387f0c5ec8c325` | Không sửa |
| `src/MCP/McpTools.php` | `sha256:b334cba94fb7d6654855c000b70b4085f8f8abc03b10e9854a49790a8d5c2e6e` | Không sửa |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` | Bất biến |

## Verification

Chưa chạy verification R7 mới. Các kết quả gần nhất còn hiệu lực từ R6:

- `php -l src/SEO/Analysis/LocalSeoAnalyzer.php`: `VERIFY-RUN-e4cd7f56-fd70-4534-a179-0d7917616d39`, exit 255, parse error.
- `php -l src/SEO/Runtime/EditorPreviewController.php`: `VERIFY-RUN-ac37eec7-1a52-4492-892a-c63f1c210746`, exit 0.
- `php vendor/bin/phpunit tests/Unit/Increment4DTest.php`: `VERIFY-RUN-5ffe2bca-d866-4692-a4cb-1ba64772f306`, exit 2, PHPUnit dừng do source parse error.

Do focused analyzer lint chưa đạt, các lệnh lint 5 file, regression và full Unit của R7 chưa được chạy.

## Test methods hiện có

1. `testReportContainsFourGroupsAndEightMetrics`
2. `testMetricsAreDeterministicForVietnameseFixture`
3. `testZeroWordCountAndInvalidTypesFailClosed`
4. `testKeywordAndPrivacyBoundariesRemainClosed`

Bốn test R7 yêu cầu bổ sung chưa được tạo.

## Guardrails và blocker

Không thực hiện network/DNS thật, không ghi DB/meta, không sửa `myseoforall.php`, không mở rộng sang 4E.

Blocker cụ thể: dòng paragraph regex của analyzer đã bị ghép lặp; các anchor sửa hẹp theo tài liệu R7 không khớp snapshot hiện tại, còn anchor ngắn/broad bị auto-review từ chối vì nguy cơ ghi đè thay đổi chưa commit. Cần một snapshot source chính xác để tiếp tục sửa an toàn.
