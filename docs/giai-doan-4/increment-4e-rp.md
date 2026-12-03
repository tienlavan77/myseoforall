# Increment 4E — Báo cáo đối chiếu

**Ngày:** 2026-12-03  
**Trạng thái:** **BLOCKED — chưa triển khai Controlled Rank Math Apply Adapter**

## Kết luận

Đặc tả `docs/giai-doan-4/increment-4e.md` yêu cầu luồng Preview → Confirm → Apply có kiểm soát cho đúng ba trường Rank Math (`title`, `meta_description`, `canonical`), snapshot rollback, rollback một bước, tích hợp vào `ApplyController`/`SeoModule`/metabox và bộ test offline mới.

Snapshot hiện tại chưa đáp ứng các tiêu chí này:

- Chưa có `src/Integrations/RankMath/RankMathApplyAdapter.php`.
- Chưa có `tests/Unit/Increment4ETest.php`.
- Chưa có `docs/giai-doan-4/increment-4e-rp.md`.
- `ApplyController` chưa nhận adapter và chưa có method rollback; nhánh ghi hiện tại vẫn gọi `CanonicalSeoMetaRepository` hoặc writer mô tả sản phẩm.
- `SeoModule` hiện chỉ đăng ký `CanonicalSeoMetaRepository`, `ApplyToken`, `ApplyFingerprint` và resolver Apply hiện hữu; chưa đăng ký adapter Rank Math.
- `EditorPreviewController` có ownership confirmation và Apply UI, nhưng thông điệp/đích lưu vẫn mô tả dữ liệu My SEO For All; chưa có hiển thị rõ Rank Math allowlist + rollback snapshot theo O4E.

## Evidence hiện có

| Thành phần | SHA-256 | Đối chiếu |
|---|---|---|
| `src/SEO/Runtime/ApplyController.php` | `092b563b834005690c7700e10fce4b86e70ce4df6576d52aac2037d1b4da7631` | Parse pass; chưa có Rank Math adapter/rollback |
| `src/SEO/Runtime/SeoModule.php` | `430d9b1cc576c0d20fbab0f7e5bb590618f38818bb8e9886fef7705d13a824e7` | Parse pass; chưa đăng ký Apply Adapter |
| `src/SEO/Runtime/EditorPreviewController.php` | `0482c8597af2b59524dfcf69f90c71bde4215b8967db165f2f248040b63662e9` | Có confirmation/Apply UI và 0 `.innerHTML` trong source hiện tại; chưa có Rank Math rollback disclosure đầy đủ |
| `src/Integrations/RankMath/RankMathMappingCatalog.php` | `93d44750fc1989b3f8157664b79eaab65e9387f7aec0c9d1e7c3bc3f801a4116` | Chỉ là catalog đọc, shipped default fail-closed |
| `src/Integrations/RankMath/RankMathReadAdapter.php` | `7b7e47ba316f62139df470f0728b47cfe28e4c8a30ab0e45f844a3d099b20992` | Chỉ đọc 3 field allowlist; không ghi/rollback |
| `tests/Unit/RankMathReadAdapterContractTest.php` | `35ccfc14a044febaf7161953d6e839400a93168d572e1701567c7c27780e064e` | Có coverage read-only, không phải Apply |
| `tests/Unit/IncrementER2SafetyTest.php` | `71a195b38d0055ddd1b140d30216cd65f0c347837882b56c9d3a0cbab1f165b7` | Có fail-closed probe/health safety |
| `tests/Unit/IncrementER6VerificationTest.php` | `39fa37914a6c3718e1f4ffee4a65953a802b54c56a58df6ed5b57e3423dce909` | Có Rank Math probe/observer/read projections |
| `myseoforall.php` | `e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` | Giữ nguyên |

## Acceptance coverage còn thiếu

- O4E-1: allowlist ghi, snapshot riêng của plugin, read-after-write, fail-closed khi writer/snapshot lỗi.
- O4E-2: ownership confirmation cho Rank Math target, stale fingerprint, raw `rank_math_*` rejection trong adapter path, rollback gates và `no_rollback_snapshot`.
- O4E-3: coexistence không phá Increment 3A/3B/3C/4D, MCP vẫn Read-Only, không ghi thương mại hoặc publish.
- Verification theo đặc tả: lint 5 file, focused `Increment4ETest.php`, 7 regression commands và full Unit chưa chạy cho 4E vì implementation/test artifact chưa tồn tại.

## Working tree

Git status chỉ ghi nhận hai file đang có thay đổi từ trước:

- `src/SEO/Runtime/EditorPreviewController.php`
- `src/SEO/Runtime/SeoModule.php`

Không sửa các file này hoặc tạo implementation 4E trong lượt đối chiếu này để bảo toàn thay đổi chưa được ủy quyền. Không có network/DNS thật hoặc DB thật được thực hiện.
