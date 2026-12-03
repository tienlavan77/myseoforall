# Yêu cầu SE: tạo script chẩn đoán Node.js / MCP / Agent

**Mục tiêu:** tạo một script shell chạy trực tiếp trên terminal để chẩn đoán lỗi:

> Không tìm thấy Node.js khả dụng.  
> Gợi ý CLI: `./bin/myseo-agent start`

Tài liệu này là yêu cầu implementation cho SE. Không tự ghi nhận rằng Node/PHP-FPM đã được sửa chỉ vì script chẩn đoán chạy thành công.

## 1. File cần tạo

Tạo:

```text
tools/diagnose-myseo-agent.sh
```

Không đặt script trong `agent-service/` hoặc `bin/`. Không tạo `.env`, PID, lock hoặc log runtime trong webroot.

Script phải executable:

```bash
chmod +x tools/diagnose-myseo-agent.sh
```

## 2. An toàn bắt buộc

Script phải bắt đầu bằng:

```bash
#!/usr/bin/env bash
set -u
```

Yêu cầu:

- Không dùng `eval`.
- Không ghép dữ liệu người dùng vào shell command.
- Không in API key, MCP token, internal token, password hoặc toàn bộ environment.
- Chỉ in path executable, version, boolean capability, exit code và mã lỗi đã redact.
- Không tự cài package, không tự sửa PHP-FPM hoặc systemd.
- Không tự start/stop daemon ở chế độ mặc định. Chỉ cho phép start khi có flag xác nhận rõ ràng, ví dụ `--start`.
- Không tạo log lâu dài. Người dùng tự redirect nếu cần:

```bash
./tools/diagnose-myseo-agent.sh 2>&1 | tee /path/ngoai-webroot/diagnose.log
```

## 3. Tham số và plugin directory

Hỗ trợ:

```bash
./tools/diagnose-myseo-agent.sh [PLUGIN_DIR] [--start]
```

Nếu không truyền `PLUGIN_DIR`, dùng thư mục cha của script:

```bash
PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
```

Kiểm tra sự tồn tại của:

```text
bin/myseo-agent
agent-service/
agent-service/package.json
agent-service/server.mjs
```

Sai cú pháp hoặc plugin directory không hợp lệ phải trả exit code `2`.

## 4. Kiểm tra bắt buộc

Script không được dừng ở lỗi một lệnh. Phải chạy hết các kiểm tra rồi mới trả exit code tổng hợp.

### A. Runtime identity

In an toàn:

```text
whoami
id -u
pwd
uname -a
```

### B. Node/npm trong shell hiện tại

Kiểm tra gracefully:

```bash
command -v node
node --version
command -v npm
npm --version
```

Nếu không tồn tại, ghi trạng thái `missing` và tiếp tục.

### C. Binary được ứng dụng cấu hình

Kiểm tra `MYSEO_NODE_BINARY` và `PATH`.

Chỉ in:

- `MYSEO_NODE_BINARY=<unset>` hoặc path;
- PATH đã redact, không in secret hay giá trị bất thường nguyên văn;
- path có chứa `/usr/local/bin`, `/usr/bin`, `/bin` hay không.

Nếu `MYSEO_NODE_BINARY` là đường dẫn tuyệt đối, kiểm tra:

```bash
test -x "$MYSEO_NODE_BINARY"
"$MYSEO_NODE_BINARY" --version
```

Nếu là `node`, kiểm tra executable qua PATH. Không dùng `eval`.

### D. PHP CLI capability

Kiểm tra:

```bash
command -v php
php --version
php -r 'echo PHP_SAPI, PHP_EOL;'
php -r 'echo function_exists("proc_open") ? "proc_open=enabled\n" : "proc_open=disabled\n";'
```

Không in toàn bộ `phpinfo()` hoặc environment.

### E. Agent CLI

Kiểm tra:

```bash
test -x "$PLUGIN_DIR/bin/myseo-agent"
```

Chạy mặc định:

```bash
"$PLUGIN_DIR/bin/myseo-agent" status
```

Chỉ in output đã redact. Không tự chạy `start` trừ khi có `--start`; nếu có flag đó phải cảnh báo rõ trước khi thực hiện. Không truyền secret qua command line.

Phân loại tối thiểu:

- `node_missing`;
- `proc_open_disabled`;
- `start_timeout`;
- `process_failed`;
- `status_ok`.

### F. Agent service và dependencies

Kiểm tra tồn tại:

```text
agent-service/package.json
agent-service/server.mjs
agent-service/node_modules/
```

Nếu có `node_modules`, chỉ chạy:

```bash
npm ls --depth=0
```

Không chạy `npm install` tự động. Không đọc/in `.env`, token, log, PID hoặc lock.

### G. Port và runtime directory

Chỉ in các giá trị không nhạy cảm:

```text
MYSEO_AGENT_PORT
MYSEO_AGENT_RUNTIME_DIR
```

Nếu runtime directory được cấu hình:

- kiểm tra tồn tại;
- kiểm tra quyền;
- cảnh báo nếu nằm trong webroot/plugin directory.

Không liệt kê nội dung runtime directory.

### H. Giới hạn PHP CLI/PHP-FPM

Phải in cảnh báo rõ:

```text
WARNING=PHP CLI environment is not PHP-FPM environment
```

Không được tuyên bố PHP-FPM nhìn thấy Node chỉ vì shell nhìn thấy Node. Nếu có diagnostic endpoint an toàn đã tồn tại thì chỉ kiểm tra path/boolean allowlist; không tạo endpoint production mới trong task này.

## 5. Exit code

- `0`: mọi kiểm tra cần thiết đạt;
- `1`: Node/CLI/service/dependency/capability có vấn đề;
- `2`: cách dùng sai hoặc plugin directory không hợp lệ.

Script phải chạy hết các kiểm tra trước khi trả `1`.

## 6. Output tối thiểu

Ví dụ format:

```text
My SEO For All Agent diagnostic
PLUGIN_DIR=...
USER=...
NODE_PATH=/usr/local/bin/node
NODE_VERSION=v26.12.1
NPM_VERSION=12.2.1
PHP_SAPI=cli
PROC_OPEN=enabled
CLI_EXECUTABLE=yes
AGENT_SERVICE_SERVER=yes
AGENT_DEPENDENCIES=missing
AGENT_STATUS=failed
AGENT_STATUS_REASON=node_missing
WARNING=PHP CLI environment is not PHP-FPM
SUMMARY=FAIL
EXIT_CODE=1
```

Không in token, password hoặc secret.

## 7. Verification bắt buộc

SE phải chạy:

```bash
bash -n tools/diagnose-myseo-agent.sh
shellcheck tools/diagnose-myseo-agent.sh
```

Nếu `shellcheck` không khả dụng, ghi rõ limitation và vẫn chạy `bash -n`.

Test tối thiểu:

```bash
./tools/diagnose-myseo-agent.sh
./tools/diagnose-myseo-agent.sh /home/data/sites/sitesdev/blog/wp-content/plugins/myseoforall
```

Nếu cần kiểm tra start có chủ đích:

```bash
./tools/diagnose-myseo-agent.sh /home/data/sites/sitesdev/blog/wp-content/plugins/myseoforall --start
```

Báo cáo implementation phải ghi:

- exit code từng lần chạy;
- output đã redact;
- Node path/version;
- PHP `proc_open` capability;
- CLI executable;
- service/dependency status;
- SHA-256 của script;
- xác nhận không tạo artifact runtime trong `agent-service/` hoặc `bin/`;
- limitation rằng PHP CLI và PHP-FPM có thể có PATH khác nhau.

Không sửa `myseoforall.php`. Không tự sửa PHP-FPM/systemd trong task này; nếu chẩn đoán xác nhận FPM không thấy `/usr/local/bin/node`, báo cáo path và chuyển Owner/DevOps cấu hình:

```ini
env[PATH] = /usr/local/bin:/usr/bin:/bin
env[MYSEO_NODE_BINARY] = /usr/local/bin/node
```

Sau khi DevOps reload PHP-FPM, kiểm tra lại WordPress UI và Test kết nối MCP/Node riêng biệt.

## 8. Cách đọc kết quả và bàn giao

Chẩn đoán được xem là **đạt** khi `SUMMARY=PASS`, `EXIT_CODE=0`, Node và npm có executable/version hợp lệ, PHP CLI báo `PROC_OPEN=enabled`, CLI agent tồn tại và `status` trả `status_ok`. Kết quả này chỉ xác nhận môi trường của shell đang chạy script.

Khi `SUMMARY=FAIL`, xử lý theo `AGENT_STATUS_REASON` và ghi lại đúng mã lỗi đã redact:

- `node_missing`: kiểm tra `MYSEO_NODE_BINARY`, PATH của tiến trình gọi agent và quyền execute.
- `proc_open_disabled`: chuyển Owner/DevOps bật capability ở PHP-FPM; không sửa policy từ script.
- `start_timeout`: kiểm tra port, runtime directory, quyền ghi và log ngoài webroot; chỉ chạy lại với `--start` sau khi đã xác nhận.
- `process_failed`: kiểm tra dependency và phiên bản Node, sau đó chạy `status` lại.

Báo cáo gửi Owner phải kèm thời điểm chạy, thư mục plugin, exit code, các dòng output đã redact, SHA-256 của script và limitation PHP CLI/PHP-FPM. Không đính kèm token, password, `.env`, PID, lock hoặc log nguyên bản.

Tài liệu này là contract cho script chẩn đoán; việc script chạy thành công không chứng minh PHP-FPM, WordPress UI hoặc MCP production đã hoạt động. Các kiểm tra đó phải được thực hiện riêng sau khi môi trường được sửa.
