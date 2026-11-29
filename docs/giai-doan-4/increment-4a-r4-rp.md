# Increment 4A — R4 report

Ngày: 2026-11-29

## Implementation

- Fixed cross-section parent remapping in `ContentElementParser` for product short descriptions and taxonomy descriptions.
- Reworked plain-text fallback to use `PREG_SPLIT_OFFSET_CAPTURE`, preserving exact byte offsets for LF and CRLF while reporting UTF-8 coordinates.
- Fixed lifecycle guards in `ContentIndexModule`: pass post ID to WordPress guards, honor `DOING_AUTOSAVE`, and support offline autosave/revision callbacks.
- Expanded Increment 4A tests with cross-section, CRLF, lifecycle status and guard coverage.

## Verification

| Check | VERIFY-RUN | Exit |
|---|---|---:|
| php -l ContentElementParser | VERIFY-RUN-6081ed3d-028f-4be9-b7c9-6bef9fcacfe4 | 0 |
| php -l ContentIndexModule | VERIFY-RUN-9ba03562-fe7c-43a5-bbeb-34b412b31270 | 0 |
| php -l Increment4ATest | VERIFY-RUN-92b74100-a69d-487b-b5cd-bc1904cfe84f | 0 |
| focused PHPUnit | VERIFY-RUN-ab9bda70-0343-4aff-b1c9-b436bd2ae340 | 0 |
| full Unit PHPUnit | VERIFY-RUN-4d31ee0b-1110-40b9-b8a0-bd6663ade392 | 0 |

Verbose focused: 12 tests, 67 assertions, 0 skipped, 0 failures, 0 errors.
Verbose full: 131 tests, 1973 assertions, 1 skipped, 0 failures, 0 errors. The skipped test is the existing PHP environment-mutation limitation.

## SHA-256

- ContentElementParser.php: sha256:cca1acc451cd0684238fd460940dcdad4e0d70f66b1e448532547dce2d264a13
- ContentIndexModule.php: sha256:6cac0d979434e4d0da0485d7f92b013651a1e7b37a374645903e5faebf9b6552
- Increment4ATest.php: sha256:2ebd33ed6fbca1dc1a4441871f6de4f638b0d6e70acace6f07666a3387730488
- myseoforall.php: sha256:e5f4042e6f396a6b6c727163552f791aab388911f8a2a2cd9eb088d8b727153d

No network or DNS access was used.
