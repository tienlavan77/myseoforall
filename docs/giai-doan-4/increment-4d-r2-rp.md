# Increment 4D — R2: Báo cáo đối chiếu

**Ngày:** 2026-12-01  
**Đặc tả:** [increment-4d-r2.md](increment-4d-r2.md)  
**Revision verification:** `6638d52b31bd665e22d83a583f3fb6fd81c541f8`  
**Trạng thái:** **CHƯA ACCEPTED**

## 1. Kết luận

R2 xác nhận các khoảng trống đã nêu trong báo cáo R4 vẫn chưa được đóng. Nền tảng analyzer, MCP và metabox tồn tại; regression `SeoCoreTest.php` đạt. Tuy nhiên chưa có test và implementation evidence đủ cho contract O4D-1 đến O4D-3, nên không thể chuyển 4D sang ACCEPTED.

## 2. Evidence hiện có

- `LocalSeoAnalyzer` giữ finding sáu trường và các kiểm tra heading, canonical URL, ảnh, liên kết và một số trường thương mại.
- `AnalyzeSeoRulesTool` đã được compose trong MCP, nhận `object_type=post|page|product` và `object_id` dương, có guard quyền đọc/privacy.
- `SeoContext` giới hạn dữ liệu theo allowlist.
- Metabox có escape dữ liệu động và DOM APIs; chưa có fixture chung chứng minh cùng analysis contract với MCP.
- Danh sách `tests/Unit` hiện không có `Increment4DTest.php`.

## 3. Verification đã chạy

| Check | Kết quả | Identity |
|---|---|---|
| `php vendor/bin/phpunit tests/Unit/SeoCoreTest.php` | PASS, exit 0 | `VERIFY-RUN-8424fe4e-2b9c-4373-ace0-884ccb5d4f02` |

Receipt gắn với commit `6638d52b31bd665e22d83a583f3fb6fd81c541f8`. Đây là regression hiện hữu, không phải focused evidence của R2.

## 4. Blocker trước ACCEPTED

1. Thiếu `tests/Unit/Increment4DTest.php`.
2. Chưa có behavior evidence cho bốn nhóm `basic_seo`, `additional`, `title_readability`, `content_readability`.
3. Chưa chứng minh focus keyword, density, URL/slug length, external dofollow, title readability, paragraph dài, rich media và H2 structure.
4. MCP report chưa có evidence cho grouping và đủ metrics: `word_count`, `keyword_density`, `h1_count`, `h2_count`, `internal_links`, `external_links`, `images_missing_alt`, `long_paragraphs`.
5. Chưa có fixture cùng input chứng minh metabox và MCP dùng chung analyzer/context builder.
6. Chưa chạy `php -l` toàn bộ PHP liên quan và full `tests/Unit` trên revision R2.
7. Chưa có evidence mới cho Rank Math read-only, blocked privacy, invalid/null types và output bounds trong focused R2 suite.

## 5. Hành động bắt buộc

- Tạo `tests/Unit/Increment4DTest.php` với fixture Việt/Anh, bốn nhóm rule, metrics, invalid/null, Rank Math read-only, blocked privacy, MCP bounds và metabox DOM safety.
- Hoàn thiện report grouping/metrics qua contract dùng chung, không nhân đôi rule và không gọi network/DNS.
- Chạy focused R2, regression SEO/MCP, `php -l` và full Unit trên cùng revision; ghi test counts, assertions, skipped, failures, errors, receipt và SHA.
- Giữ phạm vi ngoài 4E; `myseoforall.php` không được thay đổi.

**Kết luận:** R2 vẫn **CHƯA ACCEPTED** vì thiếu implementation coverage và evidence cùng revision.
