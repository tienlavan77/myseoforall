# Increment 4C — R10: Báo cáo nghiệm thu evidence provenance chain

**Ngày:** 2026-12-01  
**Mục đích:** Bàn giao evidence hoàn chỉnh cho AM/Owner quyết định nghiệm thu R9/R10.  
**Phạm vi:** provenance của JavaScript được trích từ HTML metabox và verification trên cùng revision.  
**Không thuộc phạm vi:** sửa parser, thay đổi runtime behavior, hoặc tạo receipt thủ công.

## 1. Quyết định đề nghị

**Đề nghị AM chuyển R9/R10 sang ACCEPTED**, với điều kiện AM xác nhận chuỗi evidence dưới đây đáp ứng tiêu chí nghiệm thu đã chốt.

Lý do: cả ba mắt xích verification đều PASS trên cùng commit:

1. test render/extraction tạo và kiểm tra artifact;
2. focused PHP regression test;
3. `node --check` trên đúng artifact.

Không còn blocker kỹ thuật đã nêu ở R9. SE không tự thay thế quyết định ACCEPTED của AM.

## 2. Chuỗi provenance đã được chứng minh

Chuỗi evidence được liên kết theo thứ tự:

```text
EditorPreviewController.php
  -> renderMetabox() capture
  -> HTML output digest
  -> DOMDocument/XPath script extraction
  -> myseo-agent-rendered.js
  -> node --check
```

### 2.1 Source và artifact identities

| Thành phần | Định danh |
|---|---|
| Source render | `src/SEO/Runtime/EditorPreviewController.php` |
| Source SHA | `sha256:fc1989000551616faf4aa78352dd02e7d156cd1e3d3003da053cb87a48a736b6` |
| HTML output digest | `sha256:8c279cb63903ebfafd168149543d06950308471c285cd31b2c780b8f6083ef0d` |
| Extraction method | DOMDocument/XPath trên output của `renderMetabox()` |
| Extracted artifact | `tests/fixtures/myseo-agent-rendered.js` |
| Artifact SHA | `sha256:a68de89ddc6f3d0072afa854c166f5c09c04bacd5061fd57a5a54eb60d4de9ba` |
| Provenance record | `tests/fixtures/myseo-agent-rendered.provenance.json` |
| Provenance record SHA | `sha256:6e1f7318f977542f76f6ae77e24f65bacb92a6c8e16b339f00515b59bcf84dec` |
| Generated at | `2026-12-01T00:47:04+00:00` |

Test `Increment3CTest::testSavedSeoWiringAndEditorMarkup` thực hiện render, capture HTML, chọn thẻ `<script>` bằng DOMDocument/XPath, ghi artifact và kiểm tra provenance. Artifact không được tạo bằng copy/paste JavaScript độc lập.

## 3. Verification receipts

Tất cả receipt bên dưới cùng chạy trên commit:

`6638d52b31bd665e22d83a583f3fb6fd81c541f8`

| Mục kiểm tra | Command | Kết quả | Receipt |
|---|---|---|---|
| Render/extraction provenance | `php vendor/bin/phpunit tests/Unit/Increment3CTest.php` | PASS, exit 0 | `VERIFY-RUN-0fa2bf74-f168-433b-b613-05156d4c30ba` |
| Focused Increment 4C | `php vendor/bin/phpunit tests/Unit/Increment4CTest.php` | PASS, exit 0 | `VERIFY-RUN-48d050a7-de91-4f6b-88f4-634deb8ff411` |
| Full Unit suite | `php vendor/bin/phpunit tests/Unit` | PASS | `VERIFY-RUN-82352313-8b9d-4b5c-8d83-fc823233578e` |
| JavaScript syntax | `node --check tests/fixtures/myseo-agent-rendered.js` | PASS, exit 0 | `VERIFY-RUN-37814b3b-7c1c-4b3b-a04e-fca6d181014c` |

Base SHA của focused checks: `c793f4c0e80379504be7abb44ce0058d2252e9a2`.

## 4. Acceptance matrix

| Tiêu chí | Evidence | Kết quả |
|---|---|---|
| Artifact lấy từ HTML metabox thật | `Increment3CTest::testSavedSeoWiringAndEditorMarkup` + receipt render/extraction | PASS |
| HTML output được digest | HTML digest ở mục 2.1 | PASS |
| Extraction tự động bằng DOMDocument/XPath | Test method và provenance record | PASS |
| Artifact SHA khớp provenance | Artifact SHA + sidecar SHA | PASS |
| Không dùng parser fragment cũ | Assertions trong test | PASS |
| Không dùng `.innerHTML` | Assertions trong test | PASS |
| JavaScript hợp lệ cú pháp | Node receipt | PASS |
| PHP focused regression | Increment4C receipt | PASS |
| Full Unit regression | Full Unit receipt | PASS |
| Cùng revision | Ba receipt cùng commit `6638d52...` | PASS |
| Plugin entrypoint không đổi | `myseoforall.php` SHA `e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` | PASS |

## 5. Integrity và giới hạn

- Không sửa parser hoặc runtime để tạo evidence.
- Không tự tạo hoặc suy diễn `VERIFY-RUN`; mọi identity trong báo cáo do Forge cấp.
- Không dùng receipt Node để thay thế receipt render/extraction.
- Evidence này chứng minh artifact/provenance và test behavior trên snapshot commit; không tuyên bố thay thế kiểm thử production WordPress hoặc browser integration.
- Nếu source hoặc artifact thay đổi sau commit trên, toàn bộ provenance chain và receipt phải được cấp lại.
- Không tạo artifact vận hành, credential, `.env`, PID, lock hoặc log trong `agent-service/`/ `bin/`.

## 6. Kết luận bàn giao AM

R10 đã hoàn tất việc bổ sung receipt của chính bước render/extraction, là điều kiện còn thiếu được ghi nhận ở R9. Chuỗi:

`source SHA → HTML digest → extracted artifact SHA → render/extraction receipt → node --check receipt`

đã được ghi nhận và đối chiếu trên cùng commit `6638d52b31bd665e22d83a583f3fb6fd81c541f8`.

**Trạng thái kỹ thuật:** PASS.  
**Trạng thái đề nghị:** AM/Owner xem xét chuyển **ACCEPTED**.  
**Quyền quyết định:** AM/Owner.
