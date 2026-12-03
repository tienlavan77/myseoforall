# Increment 4B R2 — Báo cáo triển khai

## Phạm vi

Đã hoàn tất 4B2-1 đến 4B2-4: nối đủ 7 MCP read-only tools vào composition root; sửa auth header dạng mảng, REST status/envelope và JSON-RPC mapping; siết draft/private, privacy filter, tham số và search filters; thêm tra cứu document theo ID và `heading_counts`; mở rộng test offline. `myseoforall.php` không sửa; 4 module health và 4 khóa AI health được giữ nguyên.

## Kiểm chứng

- PHP lint Plugin: pass, exit 0.
- PHP lint McpTools: pass, exit 0.
- PHP lint Increment4BTest: pass, exit 0.
- Focused PHPUnit: **10 tests, 17 assertions, 0 skipped, 0 failures/errors**, exit 0.
- Full Unit PHPUnit verbose: **143 tests, 2,005 assertions, 1 skipped, 0 failures/errors**, exit 0.
- Skip duy nhất: `IncrementGTest::testEmptyEnvironmentCredentialDoesNotFallbackToDatabase` do PHP runtime không hỗ trợ environment mutation.
- Tất cả chạy offline: 0 network, 0 DNS, 0 MySQL thật.

## VERIFY-RUN IDs

| Run | Kết quả | Exit |
|---|---|---:|
| `VERIFY-RUN-bc99ce66-55c7-4461-bc29-8599cf9bf95d` | lint Plugin | 0 |
| `VERIFY-RUN-e04ffbd5-6d7c-40bb-86fb-c2aff5c22b06` | lint McpTools | 0 |
| `VERIFY-RUN-9be96fad-f3d9-4d48-9bdb-1badc996f2a5` | lint Increment4BTest | 0 |
| `VERIFY-RUN-24b67c21-850c-4974-a464-4b8be0f4aa80` | focused PHPUnit | 0 |
| `VERIFY-RUN-7a94978a-58c4-4425-9383-7c0cee538ec7` | full tests/Unit | 0 |

Các run thử trung gian thất bại trong quá trình chỉnh test không đại diện kết quả cuối; verbose `run_command` cuối cùng exit 0 và không phát hành VERIFY-RUN ID.

## SHA-256 sau triển khai

| Tệp | SHA-256 |
|---|---|
| `src/Core/Plugin.php` | `sha256:a65241a846bfda637fb6c7dcd1be3ee067594359af976e99f612630bf8d1aac5` |
| `src/Index/ContentIndexRepository.php` | `sha256:689eff4aa5d9d82791573a138e90f9ace3041db938418a72bc500d61b61e69a2` |
| `src/MCP/McpAuth.php` | `sha256:11d96408b1624f336b9fa75a6dd2d80b2aec3042eb1554d8016b76e948251774` |
| `src/MCP/McpHttpController.php` | `sha256:5ea3a5327d705fcaad0bb457a4b902e941b66671ac0f33dfc9db29af7526e53b` |
| `src/MCP/McpJsonRpcDispatcher.php` | `sha256:310663be5f7b2b27784916e5208ebe2fd7fe6e8efe86a68ae12ec7b9e3db30a1` |
| `src/MCP/McpTools.php` | `sha256:63fa35c512e3ee35c6e953bcb5d215385f4d9d0252aac02ef8ca09836b020f94` |
| `tests/Unit/Increment4BTest.php` | `sha256:0947bd959f990965abec61a1a8eeb929bb2a142d6d425e93a00155182a3832be` |

Các shim PSR-4 tool trong `src/MCP/` giữ nội dung canonical, SHA: `sha256:c2298434d01023bd4ea9d1922cfdeb6994fc0b4ec803165d9aa13a6a0ba5543d`.
