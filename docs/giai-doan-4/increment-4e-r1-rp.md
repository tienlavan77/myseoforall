# Increment 4E R1 — implementation report

**Trạng thái:** **BLOCKED**

## Đã triển khai

- Tạo [RankMathApplyAdapter.php](../../src/Integrations/RankMath/RankMathApplyAdapter.php) với allowlist cố định:
  - `title -> rank_math_title`
  - `meta_description -> rank_math_description`
  - `canonical -> rank_math_canonical_url`
- Adapter lưu snapshot trước writer, giữ trạng thái chưa tồn tại bằng `exists=false`, read-after-write verify, rollback restore/delete và consume snapshot.
- Mở rộng [ApplyController.php](../../src/SEO/Runtime/ApplyController.php) bằng constructor seam tương thích ngược; khi ownership resolver trả `owned=true`, Apply chuyển qua adapter sau các gate POST, ID, capability, nonce, token, fingerprint và confirmation hiện hữu.
- Đăng ký adapter và các WordPress metadata seams trong [SeoModule.php](../../src/SEO/Runtime/SeoModule.php).
- Tạo [Increment4ETest.php](../../tests/Unit/Increment4ETest.php) cho allowlist, thứ tự snapshot/apply, rollback và ownership routing.

## Checks

- `VERIFY-RUN-8a703172-fd20-4eb3-92c4-c664eb4b70fe`: PHP lint adapter — passed, exit 0.
- `VERIFY-RUN-96a2698d-b064-4a76-850d-c36bbce1ebf8`: PHP lint ApplyController — passed, exit 0.
- `VERIFY-RUN-26a958ff-d22f-4ef4-9b14-ee1592eef7ac`: PHP lint SeoModule — passed, exit 0.
- `VERIFY-RUN-15f66b10-5632-49ad-be1e-4e978353efb8`: PHP lint Increment4ETest — passed, exit 0.
- `VERIFY-RUN-46bf50f2-5182-41c5-96aa-58ec1d0349a0`: Increment3B regression — passed, exit 0.
- `VERIFY-RUN-c079f980-b532-4e86-9b7d-ec2d713903ea`: Increment4ETest — failed, exit 1. The Forge result exposes only PHPUnit's header and no assertion detail, so the new behavior suite is not accepted.

## Current SHA-256

- `src/Integrations/RankMath/RankMathApplyAdapter.php`: `sha256:5cebebb7f4ddfdcf5cbc0629f8dfab2c02ef08c58b00fe749bb02df86077073e`
- `src/SEO/Runtime/ApplyController.php`: `sha256:531d88d675c93da5d92f345b4a7db5ed588f342f7e49e7148283de4b48dbb0dc`
- `src/SEO/Runtime/SeoModule.php`: `sha256:5bcad0c762c82067619249f523db0f11fd915e62728a5c78eb198183f0e255ab`
- `tests/Unit/Increment4ETest.php`: `sha256:86c2a0c4a026dbc10b7b81729128ef0d93d67400295d2e5c4fac024f74a8a39d`
- `myseoforall.php` remains `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d`.

## Remaining blockers

The R1 UI disclosure and a dedicated rollback HTTP route are not implemented. The focused Increment4ETest suite still fails and must be diagnosed before acceptance. MCP remains unchanged and no network, DNS, database, publish, or commercial-field operation was performed by the tests.
