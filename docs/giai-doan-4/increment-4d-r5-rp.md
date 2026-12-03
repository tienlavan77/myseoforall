# Increment 4D R5 — Báo cáo triển khai

## Nguồn và trạng thái

- Tài liệu yêu cầu: `docs/giai-doan-4/increment-4d-r5.md`
- SHA tài liệu yêu cầu: `sha256:e6e3dc04ced5485f67e9d298814474dcfdeb1e2a999f3b812abf1612b821ea96`
- Báo cáo đối chiếu R4: `docs/giai-doan-4/increment-4d-r4-rp.md`
- SHA báo cáo R4: `sha256:cbca8beb61d6174e311a247dd08e4b283cd41233b47e15e01359fe2b61e4fd5c`
- Trạng thái đầu vào: R4 chưa ACCEPTED; focused PHPUnit trước đó exit 2.

## Mã cần xử lý theo R5

1. `src/SEO/Analysis/LocalSeoAnalyzer.php`
   - Sửa regex `preg_split` của `long_paragraphs`: tách trên `$rawContent`, dùng delimiter an toàn và strip từng đoạn.
   - Bổ sung finding `url_too_long` khi slug dài hơn 75 ký tự.
   - Khôi phục fallback `focus_keyword` từ `seo['focus_keyword']`.
   - Chuẩn hóa đầy đủ ký tự tiếng Việt, gồm `đ/Đ`, trước transliteration.
   - Giữ các nhóm rule và metrics bounded hiện có.

2. `src/SEO/Runtime/EditorPreviewController.php`
   - Dùng chung `LocalSeoAnalyzer::analyzeReport(SeoContext)` trong metabox.
   - Hiển thị nhãn Local SEO cùng findings/groups đã escape.
   - Giữ 0 `.innerHTML` và 0 ghi DB/meta.

3. `tests/Unit/Increment4DTest.php`
   - Giữ bốn test hiện có.
   - Bổ sung coverage cho bốn nhóm rule, `url_too_long`, word count, tiếng Việt có dấu, HTML paragraph dài, MCP validation/privacy, và parity Metabox ↔ MCP.
   - Nếu còn đoạn chèn trùng ở cuối file gây lỗi cú pháp, chỉ xóa đoạn trùng bằng `edit_diff`.

## Guardrails

- Không sửa `myseoforall.php`.
- Không network/DNS thật.
- Không ghi DB/meta.
- Không mở rộng sang 4E.
- Fixture test không được dùng làm bằng chứng cho production migration/runtime production.

## SHA đầu vào đã xác nhận

- `src/SEO/Analysis/LocalSeoAnalyzer.php`: `sha256:0c8907c9daa463447e5269ea3ccd351f40cf1472043f8be353a830cd19b1bb98`
- `src/MCP/McpTools.php`: `sha256:b334cba94fb7d6654855c000b70b4085f8f8abc03b10e9854a49790a8d5c2e6e`
- `tests/Unit/Increment4DTest.php`: `sha256:aa457e4f209556b96b92549ef5d6e0c28ebc17e3bd74edbef5224078a620e68a`
- `src/SEO/Context/SeoContext.php`: `sha256:842794971eef0f4221bbe168055743535612e6e31a96b30902387f0c5ec8c325`
- `src/SEO/Runtime/EditorPreviewController.php`: `sha256:fc1989000551616faf4aa78352dd02e7d156cd1e3d3003da053cb87a48a736b6`
- `myseoforall.php`: `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`

## Verification

Chưa có run mới cho R5. Sau khi triển khai phải chạy:

- PHP lint cho năm file theo tài liệu R5.
- `php vendor/bin/phpunit tests/Unit/Increment4DTest.php`
- `php vendor/bin/phpunit tests/Unit/SeoCoreTest.php`
- `php vendor/bin/phpunit tests/Unit/Increment4BTest.php`
- `php vendor/bin/phpunit tests/Unit/RuntimeCompositionTest.php`
- `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit`

Báo cáo này là handoff yêu cầu R5, chưa phải xác nhận ACCEPTED.
