<!-- Đặc tả kiến trúc Increment 4D: Local SEO Analyzer nâng cao -->
# Increment 4D — Local SEO Analyzer nâng cao

**Ngày:** 2026-12-01  
**Trạng thái:** Đặc tả để triển khai; chưa phải báo cáo nghiệm thu.  
**Tham chiếu:** `docs/giai-doan-4/plan.md`, nền tảng Content Index 4A, MCP 4B và metabox 4C.

## 1. Mục tiêu và ranh giới

Xây dựng lớp phân tích SEO cục bộ, xác định kết quả từ dữ liệu hiện tại và Content Index, **0 token AI, 0 network/DNS**, để dùng chung ở Editor Metabox và MCP `analyze_seo_rules`.

Trong phạm vi:

- mở rộng `LocalSeoAnalyzer` bằng bốn nhóm rule ổn định;
- cung cấp metrics và findings có contract đóng;
- hiển thị rõ đây là phân tích của My SEO For All, không giả mạo điểm Rank Math;
- đọc Rank Math qua read adapter, không ghi dữ liệu.

Ngoài phạm vi:

- không Preview/Confirm/Apply hoặc rollback (để dành cho Increment 4E);
- không sửa `myseoforall.php`, schema WordPress lõi, Rank Math meta hay dữ liệu thương mại;
- không gọi AI, không gửi nội dung ra ngoài, không lưu cảnh báo tạm vào `postmeta`.

## 2. Outcome và contract

### O4D-1 — Phân tích deterministic

`LocalSeoAnalyzer::analyze()` nhận context đã chuẩn hóa và trả danh sách finding bounded, deterministic. Mỗi finding giữ sáu trường:

```text
code, severity, message, field, evidence, suggested_fix
```

`severity` thuộc `blocker|warning|info`; thứ tự kết quả ổn định. Không trả raw exception, secret, PII hoặc dữ liệu ngoài allowlist.

### O4D-2 — Metrics có cấu trúc

Context/result có thể cung cấp các metrics:

```text
word_count, keyword_density, h1_count, h2_count,
internal_links, external_links, images_missing_alt, long_paragraphs
```

Metric không có dữ liệu phải phân biệt với dữ liệu sai kiểu; không chia cho 0; URL chỉ được kiểm tra cú pháp/host, không fetch.

### O4D-3 — Hai consumer thống nhất

Editor Metabox và MCP tool `analyze_seo_rules` dùng cùng analyzer/context builder, không nhân đôi rule. MCP trả báo cáo có nhóm rule và metrics; metabox escape HTML và không dùng `.innerHTML`.

## 3. Bốn nhóm rule bắt buộc

### `basic_seo`

- thiếu focus keyword;
- focus keyword trong SEO title, meta description, URL/slug, đoạn mở đầu và nội dung;
- word count theo loại resource.

### `additional`

- focus keyword trong H2–H4;
- ảnh thiếu alt và keyword trong alt;
- keyword density: cảnh báo 0% hoặc nhồi nhét > 2.5%;
- URL dài > 75 ký tự;
- đếm internal/external links và ít nhất một external dofollow;
- canonical URL hợp lệ.

### `title_readability`

- keyword ở nửa đầu title;
- title ngoài khoảng khuyến nghị 30–60 ký tự;
- thiếu số trong title là gợi ý `info`;
- power word theo từ điển bounded, hỗ trợ tiếng Việt/Anh, không bắt buộc.

### `content_readability`

- paragraph dài hơn 120 từ;
- đúng một H1;
- không nhảy cấp heading;
- bài dài có cấu trúc H2 phù hợp;
- có rich media (ảnh/video/embed).

Mỗi finding phải có `group` ở tầng báo cáo tổng hợp hoặc mapping ổn định từ `code` sang group; không phá contract sáu trường hiện hữu.

## 4. Input và privacy boundary

Context chỉ nhận allowlist: resource type, title, URL/slug, meta fields, focus keyword, heading/paragraph/image/link summaries, Content Index metrics và Rank Math read-only fields (`title`, `meta_description`, `canonical`, `focus_keyword`).

- Không đọc đơn hàng, khách hàng, PII, API key, token hoặc secret.
- Element `privacy_status=blocked` không được đưa vào findings/search output.
- Rank Math active chỉ là nguồn đọc/ownership context; không đọc `rank_math_seo_score` để giả lập điểm.
- Chuẩn hóa Unicode/slug tiếng Việt deterministic và giữ UTF-8.

## 5. Tích hợp

### Editor Metabox

Hiển thị bốn nhóm rule và metrics khi mở editor, có nhãn:

`Phân tích cục bộ My SEO For All`

Nếu Rank Math active, ghi rõ Rank Math vẫn là SEO output owner. Chuỗi động phải escape an toàn; không ghi DB chỉ để cache findings.

### MCP

`AnalyzeSeoRulesTool` gọi analyzer dùng chung với input `object_type` (`post|page|product`) và `object_id` dương. Tool chỉ đọc, giới hạn output, trả lỗi đóng cho object không hợp lệ/không được phép đọc.

## 6. Nghiệm thu và verification

Tạo `tests/Unit/Increment4DTest.php` với PHPUnit offline, không MySQL/network/DNS thật, tối thiểu bao phủ:

1. đủ bốn nhóm rule trên dữ liệu Việt có dấu và tiếng Anh;
2. focus keyword thiếu, density bằng 0 và density vượt ngưỡng;
3. URL, canonical, internal/external link và dofollow;
4. H1/heading skip, paragraph dài, rich media, title length/number/power word;
5. metrics và invalid/null type phân biệt rõ;
6. Rank Math read-only, không chạm SEO score/meta ngoài allowlist;
7. blocked privacy element không xuất hiện;
8. metabox render dùng cùng analyzer, không `.innerHTML`;
9. MCP tool validate input, output bounded và không network.

Verification phải ghi vào `docs/giai-doan-4/increment-4d-rp.md`:

- `php -l` mọi PHP file sửa;
- focused `Increment4DTest.php`;
- focused regression các test SEO/MCP liên quan;
- full `tests/Unit`;
- số tests/assertions/skipped/failures/errors, `VERIFY-RUN` và SHA của mọi file sửa;
- xác nhận `myseoforall.php` không đổi và không có network/DNS thật.

Chỉ chuyển 4D sang ACCEPTED khi tất cả acceptance trên có evidence cùng revision. Việc chọn số lượng/tên ticket và manifest file thuộc quyền phân rã delivery của SL, không khóa trong đặc tả này.

---

## 7. Báo cáo triển khai R4

**Ngày:** 2026-12-01  
**Phạm vi:** đối chiếu triển khai Increment 4D hiện có với đặc tả O4D-1 đến O4D-3; chạy regression cục bộ và ghi nhận khoảng trống acceptance.  
**Quyết định kỹ thuật:** **CHƯA ACCEPTED**. R4 xác nhận nền tảng đã hiện diện và regression hiện có đạt, nhưng chưa đủ evidence để tuyên bố hoàn tất toàn bộ 4D.

### 7.1 Những phần đã có trong source

- `LocalSeoAnalyzer::analyze()` nhận `SeoContext`, trả finding bounded với sáu trường ổn định (`code`, `severity`, `message`, `field`, `evidence`, `suggested_fix`) và sắp xếp deterministic theo severity/code/field/evidence.
- Analyzer hiện kiểm tra title, meta description, content, heading, canonical URL, hình ảnh, liên kết và một số trường thương mại; không thực hiện network/DNS.
- `AnalyzeSeoRulesTool` đã được compose qua `McpTools.php`, dùng chung `LocalSeoAnalyzer` và `ContentIndexRepository`; input yêu cầu `object_type` thuộc `post|page|product` và `object_id` là số nguyên dương.
- MCP output hiện có `status`, `findings`, `word_count`, `element_count`, `heading_counts`; repository filter `include_blocked=false` và guard quyền đọc được giữ trong luồng tool.
- Metabox đã hiển thị nhóm Local SEO, escape dữ liệu động khi render và dùng DOM APIs (`createElement`, `textContent`, `appendChild`) trong phần JavaScript; không dùng `.innerHTML`.
- `SeoContext` chỉ sao chép allowlist và scalar/nested value an toàn, giữ privacy boundary trước analyzer.

### 7.2 Verification đã chạy

| Kiểm tra | Kết quả | Verification identity |
|---|---|---|
| `php vendor/bin/phpunit tests/Unit/SeoCoreTest.php` | PASS, exit 0 | `VERIFY-RUN-f7b2d625-e5fe-40d0-bb0a-997db10ceb12` |

Receipt trên commit `6638d52b31bd665e22d83a583f3fb6fd81c541f8`; Forge báo `ready_for_review=true`. Đây là regression của analyzer/context hiện hữu, không phải bằng chứng thay thế cho bộ test Increment 4D riêng.

### 7.3 Snapshot source đã đối chiếu

| File | SHA-256 |
|---|---|
| `src/SEO/Analysis/LocalSeoAnalyzer.php` | `sha256:0e58da5407c23d566e7e0de89dbb509a8506c577ff2f521117ac28639c67373f` |
| `src/SEO/Context/SeoContext.php` | `sha256:efaf6e7f9679bd785570667523a3f523203f7d13062c4cff6c56787faf36d573` |
| `src/MCP/McpTools.php` | `sha256:2e25b069b304679988a751f13f347ddeb8cb7d418e0ced5f314c38f9971e3ae1` |
| `src/MCP/AnalyzeSeoRulesTool.php` | `sha256:c2298434d01023bd4ea9d1922cfdeb6994fc0b4ec803165d9aa13a6a0ba5543d` |
| `src/SEO/Runtime/EditorPreviewController.php` | `sha256:fc1989000551616faf4aa78352dd02e7d156cd1e3d3003da053cb87a48a736b6` |
| `src/SEO/Runtime/ContentSeoInspector.php` | `sha256:033c67b87097a128de71c4adbb0a16079191077f2a0fff4049c4894f877b1bd1` |
| `myseoforall.php` | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

### 7.4 Khoảng trống bắt buộc trước ACCEPTED

1. Chưa có `tests/Unit/Increment4DTest.php`; vì vậy chưa có focused receipt bao phủ đủ bốn nhóm rule, metrics/type distinction, Rank Math read-only, blocked privacy, metabox dùng cùng analyzer và MCP output bounded.
2. Analyzer hiện chưa thể hiện đầy đủ các rule được đặc tả cho focus keyword, keyword density, URL/slug length, dofollow external link, title nửa đầu/số/power word, paragraph >120 từ, rich media và cấu trúc H2 của bài dài.
3. `AnalyzeSeoRulesTool` hiện dựng context tối thiểu từ title/content/meta và chưa chứng minh report có grouping `basic_seo`, `additional`, `title_readability`, `content_readability` hoặc metrics đầy đủ theo O4D-2.
4. Metabox hiện nhận findings từ inspector; chưa có receipt chứng minh nó gọi cùng analyzer/context builder với MCP trong một fixture chung.
5. Chưa chạy `php -l` và full Unit làm evidence R4 cho revision này; không suy diễn từ các receipt của Increment 4B/4C.

### 7.5 Hành động R4 còn lại

- Tạo `tests/Unit/Increment4DTest.php` với fixture offline cho bốn nhóm rule, Unicode Việt/Anh, metrics và invalid/null type.
- Bổ sung assertion cho Rank Math read-only, privacy blocked, metabox escaping/DOM safety và MCP validation/output bound.
- Chạy `php -l` các PHP file sửa, focused Increment4D, regression SEO/MCP liên quan và full `tests/Unit` trên cùng revision.
- Ghi command, exit code, số tests/assertions/skipped/failures/errors, `VERIFY-RUN` và SHA source vào `docs/giai-doan-4/increment-4d-rp.md` trước khi đề nghị ACCEPTED.

**Kết luận R4:** implementation nền tảng của 4D có thể tiếp tục review, nhưng trạng thái nghiệm thu phải giữ **CHƯA ACCEPTED** cho đến khi các khoảng trống và evidence nêu trên được hoàn tất trên cùng revision.