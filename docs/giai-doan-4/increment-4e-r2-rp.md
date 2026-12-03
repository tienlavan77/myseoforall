# Increment 4E R2 — implementation report

**Trạng thái:** **Sẵn sàng nghiệm thu (chờ AM duyệt)**

## Thay đổi

- Hoàn thiện [RankMathApplyAdapter.php](../../src/Integrations/RankMath/RankMathApplyAdapter.php): fail-closed cho ID/value, canonical validation, rollback presence state và cleanup snapshot.
- [ApplyController.php](../../src/SEO/Runtime/ApplyController.php): không route product description sang Rank Math; thêm `handleRollbackRequest()` và WordPress rollback handler.
- [SeoModule.php](../../src/SEO/Runtime/SeoModule.php): snapshot bền vững qua post meta namespace `_myseo_rm_rollback_<field>`, đăng ký rollback AJAX route.
- [EditorPreviewController.php](../../src/SEO/Runtime/EditorPreviewController.php): disclosure Rank Math nêu allowlist, snapshot rollback và yêu cầu Confirm; giữ DOM-safe rendering, không `.innerHTML`.
- [Increment4ETest.php](../../tests/Unit/Increment4ETest.php): mở rộng allowlist, storage failure, rollback, routing/security và rollback route behavior.

## Verification

- Lint: `VERIFY-RUN-bed1bd0d-c5a1-4c24-b806-c869dcd97649`
- Lint: `VERIFY-RUN-cbba2388-26ca-4712-bdce-1b3169ddc1db`
- Lint: `VERIFY-RUN-c47e4190-cd9a-44cd-985f-20e87999f511`
- Lint: `VERIFY-RUN-df70eaf0-8817-424b-afc5-7d8355eda1c8`
- Lint: `VERIFY-RUN-1cf59288-ee58-439b-87cf-2dcb1ea714fc`
- Focused Increment 4E: `VERIFY-RUN-2669996c-5f1d-4b32-a15b-0df13570df49` — passed, exit 0.
- Regression: `VERIFY-RUN-ebfc91bd-7552-4020-9a17-766555ebc5cd`, `VERIFY-RUN-c113a876-2549-40c1-8b79-b62891a2416d`, `VERIFY-RUN-25bd9800-d928-4b3a-ba92-43ad3ae9aed4`, `VERIFY-RUN-0b7a4f0a-d96c-44dd-b0a1-ea7f1f5f71d8`, `VERIFY-RUN-acc1507e-62c9-4d7e-a21b-b47bef78146d`, `VERIFY-RUN-b4b8897a-9fcb-4b47-8e78-13dc4bd3e170`, `VERIFY-RUN-4f3b9df7-6612-4591-b5a2-b6f7c5959263` — all passed, exit 0.
- Full Unit: `VERIFY-RUN-985766a3-df69-416e-bf4e-3d41225533d5` — passed, exit 0.

## SHA-256

| File | SHA-256 |
|---|---|
| RankMathApplyAdapter.php | `sha256:b5a82c060369b3283f628a7401824164af456de274612a406332712140807db8` |
| ApplyController.php | `sha256:9145c1f6d351023c87febda74f9abed28aefa9f868fc5b02d77a32ff5d114950` |
| SeoModule.php | `sha256:b936f74e8d88915c693096f71cc9b29e88f402255046d727295fc437a3eaecd5` |
| EditorPreviewController.php | `sha256:e82d793784263ba1150b309675fd55584b6757940488e3001ddc80406efaa942` |
| Increment4ETest.php | `sha256:17e5fc757e53984303f2177a9a3839117e7b34cf440d0624c1511c30c471cb4d` |
| myseoforall.php | `sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d` |

## Increment4ETest methods

- `testAllowlistAndVerifiedApply`
- `testApplyStorageFailuresFailClosed`
- `testRollbackRestoresExactPresenceAndConsumesSnapshot`
- `testApplyRoutingAndSecurityGates`
- `testRollbackRequestGatesAndSingleUse`

MCP registry remains read-only; tests used no network, DNS, database, publish, or commercial-field operations.
