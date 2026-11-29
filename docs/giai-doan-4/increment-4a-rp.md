# Báo cáo Increment 4A — Content Index Engine

Ngày thực hiện: 2026-11-29

## Phạm vi đã triển khai

- `src/Index/ContentIndexSchema.php`: DDL cho `myseo_index_documents` và `myseo_content_index`, khóa duy nhất theo `(object_type, object_id)`, chỉ dùng `document_id` ở bảng element, installer `dbDelta()`/wpdb và option schema version.
- `src/Index/ContentElementParser.php`: parser HTML/text cho heading, paragraph, list, blockquote, table và image alt; tọa độ dòng/ký tự UTF-8; quan hệ heading; hash và privacy blocking.
- `src/Index/ContentIndexRepository.php`: repository offline có document/element storage, truy vấn lọc, tìm kiếm clean content và xóa theo composite identity.
- `src/Index/ContentIndexer.php`: source hash, bỏ qua nguồn không đổi trước khi parse/ghi, index batch với thống kê `indexed/skipped/failed`.
- `src/Index/ContentIndexModule.php`: hook `save_post`, trash/delete post và lifecycle taxonomy allowlist; bỏ qua autosave, revision, auto-draft và taxonomy ngoài phạm vi.
- `src/Core/Plugin.php`: gọi installer trong `activate()` và đăng ký/boot module index riêng, giữ nguyên danh sách 4 module health hiện hữu.
- `tests/Unit/Increment4ATest.php`: 8 test offline, bao phủ schema, installer, parser, privacy, phân loại ID, hash skip, bulk và hook registration.

`myseoforall.php` không bị sửa; `git diff -- myseoforall.php` không có thay đổi.

## Kiểm thử

- PHP lint pass cho:
  - `src/Index/ContentIndexSchema.php`
  - `src/Index/ContentElementParser.php`
  - `src/Index/ContentIndexRepository.php`
  - `src/Index/ContentIndexer.php`
  - `src/Index/ContentIndexModule.php`
  - `src/Core/Plugin.php`
  - `tests/Unit/Increment4ATest.php`
- Focused: `php vendor/bin/phpunit --configuration phpunit.xml --filter Increment4ATest --testdox` — **PASS**, 8 tests, 28 assertions.
- Full: `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` — **PASS** qua Forge `run_check`; bộ verbose có 1 test Increment G bị skip theo fixture hiện hữu, không phải lỗi Increment 4A.

## SHA-256 hiện tại

- `src/Core/Plugin.php`: `b55e6688024d29f2acf79554b5ad1304842ab23e28eba49160c12c0f22fed2b0`
- `src/Index/ContentIndexSchema.php`: `327f74620ab9fe7fa403953a7b9d77ee88d9a2448a19c4984a61a3a71a87596a`
- `src/Index/ContentElementParser.php`: `758b6b8990b6e74b5a424df74241fb9faa32813b00429c3de53fd0eb31f746c6`
- `src/Index/ContentIndexRepository.php`: `eb2e4794554c1ad804e3fe4056d890f3f32435962fcd29d85e9fa98dd661e53d`
- `src/Index/ContentIndexer.php`: `d535e74f3e293ec3107bf824ef2cd0004df261953bbe496a4751e6185ac72550`
- `src/Index/ContentIndexModule.php`: `601a3f4a076786fb3d3a7a355199dd141bc39c31c6ab36dffcb9afaa110218d9`
- `tests/Unit/Increment4ATest.php`: `358b3c3998d420d65a81409c0789f111b387f0b4b0c508180e7c63d65f2d0726`

## Ghi chú

Các thay đổi lịch sử không liên quan đã có sẵn trong working tree trước Increment 4A được giữ nguyên và không được phục hồi hoặc xóa.