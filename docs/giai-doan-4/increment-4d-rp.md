# Increment 4D — Báo cáo triển khai R4

**Ngày:** 2026-12-01  
**Revision kiểm tra:** `6638d52b31bd665e22d83a583f3fb6fd81c541f8`  
**Trạng thái kỹ thuật:** **CHƯA ACCEPTED**

## 1. Phạm vi đối chiếu

Báo cáo này đối chiếu triển khai hiện có với các outcome O4D-1 đến O4D-3 trong [đặc tả Increment 4D](increment-4d.md). Việc kiểm tra chỉ dùng fixture offline và source trong working tree; không gọi AI, network hoặc DNS.

## 2. Phần đã hiện diện

- `LocalSeoAnalyzer::analyze()` trả finding bounded với sáu trường ổn định: `code`, `severity`, `message`, `field`, `evidence`, `suggested_fix`.
- Analyzer hiện có các kiểm tra heading, canonical URL, ảnh thiếu alt, liên kết, và một số trường thương mại; URL chỉ được kiểm tra cú pháp/host.
- `AnalyzeSeoRulesTool` được compose trong MCP, yêu cầu `object_type` thuộc `post|page|product` và `object_id` dương, đồng thời dùng repository Content Index và analyzer dùng chung.
- Luồng MCP có guard quyền đọc và lọc `privacy_status=blocked`; metabox hiện escape dữ liệu động và dùng DOM APIs thay cho `.innerHTML`.
- `SeoContext` sao chép allowlist và loại bỏ dữ liệu ngoài ranh giới SEO.

## 3. Snapshot source

| File | SHA-256 |
|---|---|
| `src/SEO/Analysis/LocalSeoAnalyzer.php` | `sha256:0e58da5407c23d566e7e0de89dbb509a8506c577ff2f521117ac28639c67373f` |
| `src/SEO/Context/SeoContext.php` | `sha256:efaf6e7f9679bd785570667523a3f523203f7d13062c4cff6c56787faf36d573` |
| `src/MCP/McpTools.php` | `sha256:2e25b069b304679988a751f13f347ddeb8cb7d418e0ced5f314c38f9971e3ae1` |
| `src/SEO/Runtime/EditorPreviewController.php` | `sha256:fc1989000551616faf4aa78352dd02e7d156cd1e3d3003da053cb87a48a736b6` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

## 4. Verification thực tế

| Kiểm tra | Kết quả | Evidence |
|---|---|---|
| `php vendor/bin/phpunit tests/Unit/SeoCoreTest.php` | PASS, exit 0 | `VERIFY-RUN-7bd3889f-ae82-4146-95aa-f73fb3dce9de` |
| Commit gắn với receipt | PASS | `6638d52b31bd665e22d83a583f3fb6fd81c541f8` |

Focused regression trên chứng minh hành vi analyzer/context hiện hữu; không thay thế bộ acceptance riêng của 4D.

## 5. Khoảng trống trước ACCEPTED

1. Chưa có `tests/Unit/Increment4DTest.php`, nên chưa có focused evidence cho đủ bốn nhóm `basic_seo`, `additional`, `title_readability`, `content_readability`.
2. Chưa chứng minh đầy đủ các rule focus keyword, keyword density, slug dài, external dofollow, title nửa đầu/số/power word, paragraph trên 120 từ, rich media và cấu trúc H2 của bài dài.
3. MCP report chưa được chứng minh có grouping bốn nhóm và metrics đầy đủ theo O4D-2 (`word_count`, `keyword_density`, `h1_count`, `h2_count`, `internal_links`, `external_links`, `images_missing_alt`, `long_paragraphs`).
4. Chưa có fixture chung chứng minh metabox và MCP gọi cùng analyzer/context builder cho cùng dữ liệu.
5. Chưa chạy `php -l` cho toàn bộ PHP file liên quan hoặc full `tests/Unit` trên revision này; không suy diễn từ receipt của increment khác.
6. Working tree đang có nhiều thay đổi và file chưa theo dõi ngoài phạm vi báo cáo. Không dùng chúng làm bằng chứng cho acceptance 4D.

## 6. Hành động cần thiết

- Bổ sung `tests/Unit/Increment4DTest.php` với fixture Unicode Việt/Anh, metrics, invalid/null type, Rank Math read-only, privacy blocked, metabox DOM safety và MCP bounds.
- Hoàn thiện analyzer/report grouping theo contract O4D.
- Chạy trên cùng revision: `php -l`, focused Increment 4D, regression SEO/MCP và full `tests/Unit`; ghi đầy đủ số tests/assertions/skipped/failures/errors cùng verification identities.
- Chỉ đề nghị ACCEPTED sau khi toàn bộ acceptance và evidence cùng revision.

**Kết luận:** nền tảng 4D đã có và regression hiện hữu đạt, nhưng evidence và coverage chưa đủ để nghiệm thu. Quyết định vẫn là **CHƯA ACCEPTED**.
