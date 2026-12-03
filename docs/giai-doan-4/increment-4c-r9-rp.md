# Increment 4C — R9 báo cáo hoàn tất provenance

**Ngày:** 2026-12-01  
**Trạng thái:** **CHƯA nghiệm thu (NOT ACCEPTED)**

## Đã xử lý

Test `Increment3CTest::testSavedSeoWiringAndEditorMarkup` lấy đúng nội dung `<script>` từ HTML do `EditorPreviewController::renderMetabox()` phát ra qua DOMDocument/XPath, ghi artifact và tạo sidecar provenance tự động. Không copy/paste JavaScript và không sửa parser.

## Provenance chain

- Source render: `src/SEO/Runtime/EditorPreviewController.php`
  - SHA: `sha256:fc1989000551616faf4aa78352dd02e7d156cd1e3d3003da053cb87a48a736b6`
- HTML output digest: `sha256:8c279cb63903ebfafd168149543d06950308471c285cd31b2c780b8f6083ef0d`
- Extracted artifact: `tests/fixtures/myseo-agent-rendered.js`
  - SHA: `sha256:a68de89ddc6f3d0072afa854c166f5c09c04bacd5061fd57a5a54eb60d4de9ba`
- Provenance record: `tests/fixtures/myseo-agent-rendered.provenance.json`
  - SHA: `sha256:6e1f7318f977542f76f6ae77e24f65bacb92a6c8e16b339f00515b59bcf84dec`
- Extraction method: DOMDocument/XPath script text from `renderMetabox` output.
- Generated at: `2026-12-01T00:47:04+00:00`

Assertions verify no parser fragment, invalid double escaping, or `.innerHTML`.

## Verification

| Check | Result |
|---|---|
| `php vendor/bin/phpunit tests/Unit/Increment3CTest.php` | PASS — `VERIFY-RUN-c0975979-cef0-424d-b995-a270424dc4ed` |
| `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` | PASS — `VERIFY-RUN-ddc3f0db-37d5-4186-ab3a-a05535d30bcb` |
| `php vendor/bin/phpunit tests/Unit` | PASS — `VERIFY-RUN-82352313-8b9d-4b5c-8d83-fc823233578e` |
| `node --check tests/fixtures/myseo-agent-rendered.js` | PASS, governed Node command exit 0 |
| PHP source lint | Previously PASS on unchanged source SHA |

`myseoforall.php` remains `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`.

R9 remains **CHƯA nghiệm thu** because the provenance chain for the rendered JavaScript fixture has not yet been accepted as complete. This is a provenance limitation, not an implementation failure.

## Phần còn thiếu và cách cấp

Chỉ còn một điều kiện chưa được xác nhận ở mức nghiệm thu:

- **Provenance của `tests/fixtures/myseo-agent-rendered.js`:** cần evidence độc lập chứng minh fixture được trích tự động từ HTML metabox do `EditorPreviewController::renderMetabox()` tạo ra, trên cùng revision. Evidence phải liên kết source SHA → HTML output digest → fixture SHA, kèm phương thức trích xuất và receipt của bước tạo artifact. Các SHA/provenance đang ghi ở trên được giữ nguyên; việc liệt kê chúng không tự thay thế evidence liên kết này.

Receipt `node --check` đã được Forge cấp qua `run_check`:

- Command: `node --check tests/fixtures/myseo-agent-rendered.js`
- Result: PASS, exit code `0`
- Verification identity: `VERIFY-RUN-37814b3b-7c1c-4b3b-a04e-fca6d181014c`
- Commit: `6638d52b31bd665e22d83a583f3fb6fd81c541f8`

Vì vậy không còn thiếu verification identity cho Node. Technical reconciliation chỉ còn nhằm xác nhận rằng provenance chain hiện có được Forge/Node chấp nhận cho nghiệm thu. Không sửa parser hoặc test để xử lý vấn đề provenance hồ sơ.
