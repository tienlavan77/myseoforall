# Increment 4D — R9 Report

**Ngày:** 2026-12-03  
**Trạng thái:** **BLOCKED — chờ bổ sung 4 test bắt buộc và nghiệm thu**

## Phạm vi đối chiếu

Đã đọc yêu cầu tại `docs/giai-doan-4/increment-4d-r9.md` và snapshot hiện tại của các file liên quan. R9 yêu cầu `tests/Unit/Increment4DTest.php` có 8 test method; snapshot hiện tại vẫn chỉ có 4 method cũ, nên chưa đủ điều kiện “Sẵn sàng nghiệm thu”.

## Snapshot SHA-256

| File | SHA-256 | Ghi nhận |
|---|---|---|
| `tests/Unit/Increment4DTest.php` | `aa457e4f209556b96b92549ef5d6e0c28ebc17e3bd74edbef5224078a620e68a` | Chưa thay đổi; còn 4 test |
| `src/SEO/Analysis/LocalSeoAnalyzer.php` | `d37e2d077eb25c7e3b42d65696a3b0f89f8b9f29e242dbe2d21dbb3974ffb17d` | R8 snapshot |
| `src/SEO/Runtime/EditorPreviewController.php` | `7fd0071acd45d4d3604edb9dd90bcdc67627aae78ebceda22ee9505326c1d032` | R8 snapshot |
| `src/SEO/Context/SeoContext.php` | `842794971eef0f4221bbe168055743535612e6e31a96b30902387f0c5ec8c325` | Không sửa |
| `src/MCP/McpTools.php` | `b334cba94fb7d6654855c000b70b4085f8f8abc03b10e9854a49790a8d5c2e6e` | Không sửa |
| `myseoforall.php` | `e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` | Xác nhận không đổi |

## Test methods hiện có

1. `testReportContainsFourGroupsAndEightMetrics`
2. `testMetricsAreDeterministicForVietnameseFixture`
3. `testZeroWordCountAndInvalidTypesFailClosed`
4. `testKeywordAndPrivacyBoundariesRemainClosed`

Bốn method R9 còn thiếu:

- `testAllFourGroupsAndNewRulesClassifyDeterministically`
- `testVietnameseDiacriticSlugAndSeoFocusKeywordFallback`
- `testAnalyzeSeoRulesToolValidatesInputsEnforcesPrivacyAndReturnsGroupsMetrics`
- `testMetaboxAndMcpShareAnalyzeReportContractSafely`

## Verification đã chạy

| VERIFY-RUN | Lệnh | Kết quả |
|---|---|---|
| `VERIFY-RUN-67f153e4-dddd-45df-a6c2-4be3a1272e6c` | `php -l tests/Unit/Increment4DTest.php` | exit 0 |
| `VERIFY-RUN-ed43fe09-0e01-451f-b9c6-4ce4eb154aff` | `php -l src/SEO/Analysis/LocalSeoAnalyzer.php` | exit 0 |
| `VERIFY-RUN-d5889aae-4330-4a69-af8b-ccee73e98e3c` | `php vendor/bin/phpunit tests/Unit/Increment4DTest.php` | PASS, nhưng snapshot chỉ chạy 4 test |

Các lệnh lint còn lại, regression suite và full Unit theo R9 chưa chạy trong lượt này. Không có cơ sở ghi nhận R9 ACCEPTED.

## Giới hạn và bước tiếp theo

Không sửa source hoặc test trong lượt này để tránh ghi đè các thay đổi đang tồn tại trong working tree. Cần bổ sung đúng 4 test method vào `tests/Unit/Increment4DTest.php`, sau đó chạy lại toàn bộ verification R9 và cập nhật báo cáo bằng các `VERIFY-RUN-<uuid>` do Forge cấp.
