<!-- Hướng dẫn xử lý blocker Increment 4C R9 -->
# Increment 4C — R9: Hoàn tất provenance và receipt JavaScript

**Ngày:** 2026-12-01  
**Cơ sở đối chiếu:** `docs/giai-doan-4/increment-4c-r8-rp.md` (`sha256:87ea58138f847ab1f04105a24b1cdf30b96993bc9dc18b2673ec239a94506098`).

## Kết luận

**CHƯA thể chuyển Increment 4C sang ACCEPTED.** Báo cáo R8 xác nhận toàn bộ PHP focused/full Unit và các kiểm tra Node đều exit 0, nhưng còn thiếu hồ sơ chứng minh:

1. `tests/fixtures/myseo-agent-rendered.js` được trích trực tiếp từ HTML metabox;
2. artifact và source render thuộc cùng revision;
3. `node --check` có receipt/verification identity được Forge chấp nhận.

Không sửa lại parser hoặc mở rộng tính năng nếu không có evidence cho thấy parser sai. Đây là blocker về provenance/verification, không phải kết luận implementation đang lỗi.

## Bằng chứng hiện tại

- `src/MCP/AgentStreamController.php`: `sha256:db86b52de9d703f12b30a35ab3090ebfa984322d627c879e2df3f0f49402844d`.
- `tests/Unit/Increment4CTest.php`: `sha256:d55f2aa858ee161851984267963caae179603755b73b55b6368668ee789d56dd`.
- `tests/fixtures/myseo-agent-rendered.js`: `sha256:a68de89ddc6f3d0072afa854c166f5c09c04bacd5061fd57a5a54eb60d4de9ba`.
- `myseoforall.php`: bất biến, `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`.
- PHP focused/full Unit đã PASS theo các receipt R8; không tái sử dụng các receipt đó làm receipt cho artifact provenance.

## Hướng dẫn bắt buộc cho SE

### 1. Tạo provenance có thể kiểm chứng

- Dùng đúng fixture/render seam hiện hành để tạo HTML metabox từ source `EditorPreviewController.php` cùng revision.
- Trích thẻ `<script>` từ HTML output bằng cơ chế tự động, không copy/paste hoặc viết lại JavaScript bằng tay.
- Ghi lại đủ định danh liên kết: SHA của source PHP dùng để render, SHA của HTML output (hoặc digest nội dung output), SHA của script trích xuất, đường dẫn artifact trong project và thời điểm/receipt tạo artifact.
- Nếu HTML output không được phép lưu lâu dài, lưu digest/provenance record trong thư mục test/docs được policy cho phép; không tạo artifact vận hành trong `agent-service/` hoặc `bin/`.
- Artifact hiện tại chỉ được dùng làm evidence nếu chứng minh được nó được tạo theo chuỗi trên; nếu không, tạo artifact mới và ghi SHA mới.

### 2. Nhận receipt `node --check` hợp lệ

- Chạy `node --check` trên đúng script được trích xuất, với artifact nằm trong phạm vi project mà Forge Verification Service cho phép.
- Ghi command, exit code, `VERIFY-RUN`/verification identity do Forge cấp, artifact SHA và source SHA.
- Nếu Forge không cấp `VERIFY-RUN` cho Node command, không tự đặt tên receipt. Hãy ghi rõ limitation và dùng cơ chế verification được Node/Forge hỗ trợ để cấp identity; không biến stdout `exit 0` thành receipt giả.
- Có thể dùng script fixture/verification trong `tests/fixtures/` hoặc thư mục docs được phép, nhưng phải phân biệt rõ fixture đã render tự động với JavaScript viết tay.

### 3. Assertions provenance và nội dung

Bằng chứng R9 phải xác nhận script trích xuất:

- `node --check` PASS;
- không còn fragment parser cũ hoặc double-escape sai;
- không dùng `.innerHTML`;
- đúng script được render từ metabox, không phải một file JS độc lập chỉ có nội dung tương tự.

Các assertion này không thay thế `node --check` receipt; chúng bổ sung cho provenance chain.

### 4. Verification cuối

Sau khi hoàn tất evidence, chạy lại trên cùng revision:

- `php -l` mọi PHP file sửa (nếu có);
- focused `Increment4CTest.php`;
- focused `Increment3CTest.php`;
- full `tests/Unit`;
- `node --check` artifact render và các Node source đã yêu cầu;
- ghi tests/assertions/skipped/failures/errors, verification identities, SHA toàn bộ file liên quan;
- xác nhận `myseoforall.php` giữ nguyên SHA;
- xác nhận `agent-service/` và `bin/` không có `.htaccess`, `.env`, PID, lock hoặc log.

## Tiêu chí nghiệm thu

Chỉ ghi **PASS/ACCEPTED** khi provenance chain của script HTML và receipt Node được Forge/Node xác nhận rõ ràng, đồng thời PHP focused/full Unit vẫn PASS trên cùng revision. Nếu hệ thống không hỗ trợ receipt Node, phải báo cáo limitation cho Owner/AM thay vì tự ghi ACCEPTED; khi đó implementation có thể được ghi là technically passing nhưng hồ sơ nghiệm thu vẫn chưa hoàn tất.

## Cập nhật xác minh SE — 2026-12-01

Đã chạy lại focused verification trên revision được Forge ghi nhận:

- **Command:** `php vendor/bin/phpunit tests/Unit/Increment4CTest.php`
- **Status:** `passed`
- **Exit code:** `0`
- **VERIFY-RUN:** `VERIFY-RUN-48d050a7-de91-4f6b-88f4-634deb8ff411`
- **Commit SHA:** `6638d52b31bd665e22d83a583f3fb6fd81c541f8`
- **Base SHA:** `c793f4c0e80379504be7abb44ce0058d2252e9a2`

Kết quả này xác nhận `Increment4CTest.php` đang PASS trên revision nêu trên. Receipt này chỉ chứng minh focused PHP test; không thay thế provenance chain của JavaScript được trích từ HTML metabox và không thay thế receipt `node --check`.

## Kết luận nghiệm thu R9

**CHƯA nghiệm thu / chưa ACCEPTED.**

Bằng chứng đã được cấp:

- **Focused PHP test:** `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` — PASS, exit code `0`.
- **VERIFY-RUN PHP:** `VERIFY-RUN-48d050a7-de91-4f6b-88f4-634deb8ff411`.
- **Node syntax check:** `node --check tests/fixtures/myseo-agent-rendered.js` — PASS, exit code `0`.
- **VERIFY-RUN Node:** `VERIFY-RUN-37814b3b-7c1c-4b3b-a04e-fca6d181014c`.
- Hai receipt cùng commit `6638d52b31bd665e22d83a583f3fb6fd81c541f8`.

Receipt Node đã được Forge cấp hợp lệ. Hồ sơ còn thiếu duy nhất là provenance chain chứng minh `tests/fixtures/myseo-agent-rendered.js` được trích tự động từ HTML metabox bằng source cùng revision, gồm source SHA, HTML digest và liên kết tạo artifact.

Vì vậy receipt focused PHP và receipt Node không được dùng thay thế provenance JavaScript.

Các SHA đang được ghi nhận:

- `src/MCP/AgentStreamController.php`: `sha256:db86b52de9d703f12b30a35ab3090ebfa984322d627c879e2df3f0f49402844d`
- `tests/Unit/Increment4CTest.php`: `sha256:d55f2aa858ee161851984267963caae179603755b73b55b6368668ee789d56dd`
- `tests/fixtures/myseo-agent-rendered.js`: `sha256:a68de89ddc6f3d0072afa854c166f5c09c04bacd5061fd57a5a54eb60d4de9ba`
- `myseoforall.php` vẫn bất biến: `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`

**Trạng thái kỹ thuật:** focused PHP test và `node --check` đều đạt.  
**Trạng thái hồ sơ nghiệm thu:** còn thiếu provenance chain; R9 chưa được ACCEPTED.

## Cách cấp evidence còn thiếu

Provenance chain phải được cấp bằng một fixture/render test tự động: render HTML metabox từ `EditorPreviewController.php` ở đúng revision, tính digest HTML, trích thẻ `<script>` bằng parser, ghi artifact và liên kết source SHA → HTML digest → fixture SHA. Hồ sơ này phải được lưu trong `tests/` hoặc `docs/`, không lấy từ thao tác copy/paste.

Receipt `node --check` đã được Forge cấp qua `run_check`, nên không còn thiếu receipt Node. Sau khi provenance chain được ghi nhận và đối chiếu với fixture SHA `a68de89ddc6f3d0072afa854c166f5c09c04bacd5061fd57a5a54eb60d4de9ba`, Owner/AM có thể đánh giá lại trạng thái ACCEPTED.
