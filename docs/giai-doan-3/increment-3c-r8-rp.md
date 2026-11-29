<!-- Báo cáo triển khai và xác minh Increment 3C R8. -->
# Increment 3C R8 — Báo cáo triển khai

**Ngày:** 2026-11-29  
**Đặc tả:** [Increment 3C R8](increment-3c-r8.md)  
**Kết quả:** Mã đã cập nhật; bộ kiểm thử `tests/Unit` qua Forge, exit code `0`.

## Thay đổi và SHA-256

| File | SHA-256 sau chỉnh sửa |
| --- | --- |
| `src/SEO/Runtime/WooCommerceProductReader.php` | `sha256:46a9dc98f51a4f7bc51d644c444d9ba0c03cd12a83d70e9044583d497419454f` |
| `tests/Unit/Increment3CTest.php` | `sha256:bee9cea2c305028f0ca41eb2e7482c8dcec070aa4e5df2b93d8e511e834815a9` |

- Khi bắt đầu R8, working tree đã không còn dòng PHP thừa dưới `containsPrivateText()`. Bản cuối giữ kiểm tra dữ liệu riêng tư trước khi cắt văn bản và kiểm tra kết quả `parse_url()` trước khi đọc khóa. URL có thành phần thông tin đăng nhập, kể cả username `0`, bị loại. Canonical không hợp lệ bị bỏ hẳn khỏi payload; các trường SEO hợp lệ vẫn được giữ.
- O1: kiểm thử title, meta description, canonical, escaping và các trường hợp chặn riêng cho Rank Math, plugin SEO khác, trạng thái ownership và rủi ro trùng lặp. Kiểm thử xác nhận editor đọc `OwnershipRegistry` và snapshot từ `CanonicalSeoMetaRepository` qua hai callback do `SeoModule` tạo.
- O2: kiểm thử sản phẩm variable dạng array/object, variation có và thiếu parent, bảy dấu hiệu dữ liệu riêng tư ở sau giới hạn cắt trên cả bốn trường văn bản, và loại URL local/private khỏi cả URL sản phẩm lẫn canonical.
- O3: phân tích HTML thực tế để kiểm tra Saved SEO nằm trong metabox, trạng thái trống, escaping và không có bảng; kiểm tra script đã render dùng `textContent` để cập nhật Saved SEO và không dùng `.innerHTML`.
- Prompt: chạy cả ba task qua provider với transport và resolver giả. Kiểm tra chỉ dẫn JSON, khóa theo task, không có khóa API fixture trong body, kết quả hợp lệ qua validator và phản hồi có Markdown fence bị từ chối.

## Kiểm chứng Forge

| Lệnh qua `run_check` | VERIFY-RUN | Exit code | Kết quả |
| --- | --- | ---: | --- |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | `VERIFY-RUN-3456858a-a519-48bd-a5a4-c45dfe7e8566` | 255 | Lần đầu: PHP phát hiện import trùng trong test; đã sửa. |
| `php vendor/bin/phpunit --configuration phpunit.xml tests/Unit` | `VERIFY-RUN-5de451b6-aa5c-4860-a4ee-4090c9276629` | 0 | Passed trên hai file thay đổi. |

Base SHA do Forge ghi nhận: `d4b1696aa9b621bcdd3e85c0af1a9131f071cccd`. HEAD khi chạy: `c7749d016aacbb6f63d57cad82e890935392aee3`. Kiểm chứng chạy trên thay đổi trong working tree.

| Thống kê PHPUnit | Kết quả có bằng chứng |
| --- | --- |
| Tests / assertions / skipped | Forge không trả số đếm trong kết quả `run_check`. |
| Failures / errors | Không có lỗi làm suite thất bại; Forge trả `passed`, exit code `0`. |

Bộ `tests/Unit` bao gồm 3A, 3B, 3C và G. Không chạy lại từng file và không chạy hai lệnh lint riêng: lượt kiểm chứng cuối dùng một lệnh bao phủ bộ Unit theo yêu cầu chạy một `run_check`. Không chạy PHPUnit qua `run_command --verbose`: công cụ này không cho phép dùng để kiểm chứng. Do đó không xác nhận số test skip của lượt chạy; `IncrementGTest::testEmptyEnvironmentCredentialDoesNotFallbackToDatabase()` có điều kiện skip nếu PHP không cung cấp `putenv()`.

Không chỉnh sửa `myseoforall.php`. Code và fixture R8 tạo **0 kết nối mạng và 0 truy vấn DNS thật**: kiểm tra URL dùng hàm PHP tại chỗ, còn sáu lượt gateway trong fixture dùng resolver và transport giả. Đây là kết quả kiểm thử offline, không phải đo đạc trên WordPress/WooCommerce đang chạy.
