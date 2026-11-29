# Increment 4A — R3 report

Ngày: 2026-11-29

## Thay đổi

- Sửa fallback parser để tích lũy byte offset bằng `strlen()`, trong khi `char_start/char_end` vẫn là UTF-8 code-point offsets.
- Tách parent hierarchy giữa các section khi parse product/taxonomy; parent không xuyên từ content sang short description hoặc term description.
- Sửa các nhánh wpdb của repository: không phụ thuộc trực tiếp vào hằng `ARRAY_A`, dùng `prepare()`, mặc định lọc `privacy_status = clean`, hỗ trợ filter section/type/line range, document filters/search/limit/offset và search element an toàn.
- `myseoforall.php` không thay đổi.

## Verification

### Lint

| File | VERIFY-RUN | Exit |
|---|---|---:|
| src/Index/ContentElementParser.php | VERIFY-RUN-0673c1ae-3979-4608-88d8-2ecbb2df162d | 0 |
| src/Index/ContentIndexRepository.php | VERIFY-RUN-2b33bd69-7277-4bb6-b70d-d35005ad99b9 | 0 |
| src/Index/ContentIndexer.php | VERIFY-RUN-94592a27-55e6-42f9-a8ba-bdad2f12919d | 0 |
| src/Index/ContentIndexSchema.php | VERIFY-RUN-6f828c61-e9ea-44f1-8ec8-b67e2b3851a2 | 0 |
| src/Index/ContentIndexModule.php | VERIFY-RUN-dcbce4fb-1444-47ca-84ef-66c38cfab308 | 0 |
| src/Core/Plugin.php | VERIFY-RUN-511642ed-16c2-4d73-8901-ae6188b76c0e | 0 |
| tests/Unit/Increment4ATest.php | VERIFY-RUN-c8b169fc-b10d-4c41-85d6-7b0833440f43 | 0 |

Focused check: `VERIFY-RUN-d2ba5b7b-6827-4331-a9da-e4046b6a416b`, exit 0. Verbose result: 10 tests, 59 assertions, 0 skipped, 0 failures, 0 errors.

Full Unit check: `VERIFY-RUN-687ae511-fce2-43be-be72-d08801340c64`, exit 0. Verbose result: 129 tests, 1965 assertions, 1 skipped, 0 failures, 0 errors. Skip is the pre-existing environment-mutation limitation in IncrementGTest.

## SHA-256

- src/Index/ContentElementParser.php: sha256:9b59c61d126c93daa0651ef51c9e6f6892fd81d2622b521d0532c8b1a80d30e3
- src/Index/ContentIndexRepository.php: sha256:2ac690f90a4a05478985aaecfbb78302632b42f3fa0be26a922942221ea7f763
- src/Index/ContentIndexer.php: sha256:f9ce06334614e3b38d161b4031aad8f211f209bf0e5daac93abc2420df4894bf
- src/Index/ContentIndexSchema.php: sha256:c46d0ad2ee978d961eda03f512d3e2365a918b5a7e974712db977d66119988f0
- src/Index/ContentIndexModule.php: sha256:601a3f4a076786fb3d3a7a355199dd141bc39c31c6ab36dffcb9afaa110218d9
- src/Core/Plugin.php: sha256:b55e6688024d29f2acf79554b5ad1304842ab23e28eba49160c12c0f22fed2b0
- tests/Unit/Increment4ATest.php: sha256:157133b9de8c580f9e58ecf27745e9bbc7dd5ca1a9d22365944bb383e7d24b72
- myseoforall.php: sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d

Network/DNS access was not used.
