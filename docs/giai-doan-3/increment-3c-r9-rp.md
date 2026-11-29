<!-- Mục đích nghiệp vụ: ghi nhận audit và verification Increment 3C R9. Mô tả kỹ thuật: lưu SHA, receipts Forge, số liệu PHPUnit và giới hạn môi trường. -->
# Increment 3C R9 — Báo cáo audit và verification

**Ngày:** 2026-11-29  
**Cơ sở:** `docs/giai-doan-3/increment-3c-r9.md`

R9 không yêu cầu sửa implementation khi source đã đúng. Tôi giữ nguyên `WooCommerceProductReader.php` và bổ sung regression fixtures vào `Increment3CTest.php` cho từng dạng gán bí mật, URL credential với username thông thường và các assertion payload runtime.

## SHA-256 working tree

| File | SHA-256 |
| --- | --- |
| `src/SEO/Runtime/WooCommerceProductReader.php` | `sha256:46a9dc98f51a4f7bc51d644c444d9ba0c03cd12a83d70e9044583d497419454f` |
| `tests/Unit/Increment3CTest.php` | `sha256:6da36786eda6f556bb1fc595eb09b443d948d22ee7fd75d7fca7c56001697995` |

Working tree revision tại verification: branch `codex/increment-3b`, HEAD `c7749d016aacbb6f63d57cad82e890935392aee3`, chưa commit các thay đổi R9. `myseoforall.php` không đổi.

## Verification receipts

| Command | VERIFY-RUN | Exit |
| --- | --- | ---: |
| `php -l src/SEO/Runtime/WooCommerceProductReader.php` | `VERIFY-RUN-1851a797-7e1e-49b2-a90e-fb1c88265a8e` | 0 |
| `php -l tests/Unit/Increment3CTest.php` | `VERIFY-RUN-6225d626-aa53-4bf9-9a55-ffa77b6b5ebc` | 0 |
| `php vendor/bin/phpunit tests/Unit/Increment3CTest.php` | `VERIFY-RUN-f74046fa-98aa-44b8-ac05-7f986a2af661` | 0 |
| `php vendor/bin/phpunit tests/Unit/Increment3BTest.php` | `VERIFY-RUN-c7ca80d3-671a-44a0-adff-0e2f64a4b314` | 0 |
| `php vendor/bin/phpunit tests/Unit/Increment3ATest.php` | `VERIFY-RUN-05a837c0-d846-4555-a712-715d8737419e` | 0 |
| `php vendor/bin/phpunit tests/Unit/IncrementGTest.php` | `VERIFY-RUN-6d7a8c0d-f5bf-4711-ab56-b2079054647b` | 0 |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | `VERIFY-RUN-a190a467-cb4e-4604-9b68-bdac9f71c780` | 0 |

Focused verbose evidence from `run_command`:

- `Increment3CTest.php`: **8 tests, 271 assertions, 0 skipped, 0 failures, 0 errors**.
- `IncrementGTest.php`: **13 tests, 305 assertions, 1 skipped, 0 failures, 0 errors**. Skip nguyên văn: `Environment mutation is unavailable in this PHP runtime.`

Full verbose evidence:

- `tests/Unit`: **119 tests, 1906 assertions, 1 skipped, 0 failures, 0 errors**.
- Skip duy nhất là `IncrementGTest::testEmptyEnvironmentCredentialDoesNotFallbackToDatabase` vì PHP runtime không cung cấp khả năng mutate environment.

Forge từ chối command có `--log-junit` với `INPUT_INVALID`; không có JUnit receipt. Lịch sử failed attempt R8 do import trùng được giữ trong báo cáo R8 và không được tính là run thành công.

## Acceptance evidence

- Privacy scan chạy trước projection/truncation trên `description`, `short_description`, `seo.title`, `seo.meta_description`; matrix thực thi email, phone, Bearer, `sk-`, API key, token, secret, password, credential URL và PEM. Mỗi case assert `payload_status = rejected`, `payload_reason = privacy_policy`, `provider_payload = null`.
- URL matrix assert runtime loại loopback IPv4/IPv6, `.local`, malformed URL và userinfo kể cả username `0`; public HTTPS và canonical public vẫn giữ nguyên. Invalid canonical không tồn tại dưới dạng key null.
- Saved SEO được kiểm tra trong HTML render thực tế, trạng thái empty, escaping, DOM-safe update bằng `textContent`, không có table và không dùng `.innerHTML`.
- Ba task gateway được chạy với fake transport/resolver; prompt strict JSON, fenced response bị từ chối và fixture secret không xuất hiện trong request body. Không có network hoặc DNS thật.
