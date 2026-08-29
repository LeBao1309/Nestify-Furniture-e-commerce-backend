# 15 — Production Operations Defense Guide

> Bộ trả lời phản biện cho setup, Docker, CI/CD, migration, TLS, Vertex AI,
> backup và recovery. Nội dung dựa trên môi trường production đã kiểm chứng ngày
> 2026-07-25, không phải kiến trúc giả định.

---

## 1. Câu trả lời tổng quan 60 giây

Nestify backend chạy trên một GCP Compute Engine VM tại Singapore, cấu hình
`e2-standard-2` gồm 2 vCPU, 8 GiB RAM và đĩa balanced 80 GB. Ứng dụng được đóng
gói thành image PHP 8.4, lưu tại GHCR và vận hành bằng Docker Compose cùng nginx,
PostgreSQL 16/pgvector, Redis, queue worker và scheduler.

Push vào nhánh `production` kích hoạt GitHub Actions theo chuỗi
test → build → deploy. Pipeline triển khai image theo commit SHA, dừng worker,
chạy migration đúng một lần trong release container, chỉ thay HTTP app khi
migration thành công rồi mới bật lại queue và scheduler.

API dùng domain `api.nestify.asia`, HTTPS Let's Encrypt và tự gia hạn bằng
Certbot. Vertex AI dùng service account gắn trực tiếp vào VM qua ADC, không lưu
JSON key. PostgreSQL được dump hằng ngày lúc 02:00, giữ local 7 ngày và sao chép
sang bucket GCS riêng tư; GCS giữ 30 ngày và Soft Delete thêm 7 ngày.

DNS API trỏ thẳng vào IP tĩnh của VM; hiện không có Cloudflare proxy, WAF hoặc
load balancer đứng trước. Vì vậy Nginx là biên Internet-facing và là nơi kết
thúc TLS.

---

## 2. Sơ đồ triển khai

```text
Developer
   |
   | push production
   v
GitHub Actions
   test -> build image -> GHCR -> SSH deploy by commit SHA
                                      |
                                      v
                            GCP Compute Engine VM
Internet -> DNS -> nginx :443 -> PHP-FPM app
                                  |       |
                                  |       +-> Redis
                                  +----------> PostgreSQL + pgvector
                                  |
                                  +-> queue / scheduler
                                  +-> Vertex AI via metadata ADC

PostgreSQL -> daily pg_dump -> local 7 days -> private GCS 30 days
```

---

## 3. Setup và lựa chọn hạ tầng

### Q-OPS-01 — Vì sao chọn một VM thay vì Kubernetes?

**Trả lời ngắn:** Quy mô đồ án và tải hiện tại chưa cần orchestration phân tán.
Một VM giảm chi phí và độ phức tạp vận hành nhưng vẫn bảo đảm tính tái lập bằng
Docker Compose.

**Trả lời sâu:** Kubernetes giải quyết autoscaling, service discovery,
multi-node scheduling và self-healing ở quy mô lớn. Nestify hiện có một backend
và một bộ stateful service nhỏ. Dùng Kubernetes lúc này tăng số thành phần phải
bảo trì mà chưa tạo lợi ích tương xứng. Điểm đánh đổi được thừa nhận là VM còn
là single point of failure; backup off-site bảo vệ dữ liệu nhưng chưa tạo HA.

### Q-OPS-02 — Vì sao chọn `e2-standard-2`, 8 GiB RAM?

**Trả lời ngắn:** VM chạy đồng thời app, PostgreSQL, Redis, nginx, queue và
scheduler. 8 GiB tạo đủ headroom cho build-free deployment, DB cache và job nền.

**Bằng chứng:** Sau khi stack chạy, quan sát thực tế còn khoảng 6.9 GiB available;
đây là cấu hình an toàn hơn e2-medium 4 GiB mà không cần e2-standard-4.

### Q-OPS-03 — 80 GB có lãng phí không?

**Trả lời ngắn:** Dung lượng hiện dùng ít nhưng disk chứa DB volume, Docker
images, logs và backup local. 80 GB giảm rủi ro đầy đĩa khi nhiều release/image
tích lũy; script deploy vẫn chỉ giữ năm image gần nhất và backup local chỉ giữ
bảy ngày.

### Q-OPS-04 — Vì sao VM có scope `cloud-platform` mà vẫn gọi là least privilege?

**Trả lời ngắn:** Access scope chỉ là giới hạn trên kiểu cũ; IAM role của service
account mới quyết định API nào thực sự được phép.

**Trả lời sâu:** VM cần token có scope cloud-platform để gọi Vertex và GCS.
Service account chỉ được cấp các role cần thiết: Vertex AI user, log/metric
writer và quyền object bucket-scoped. Không cấp Owner/Editor cho workload.

### Q-OPS-05 — Vì sao DB và Redis đặt trong Docker?

**Trả lời ngắn:** Giúp toàn bộ runtime tái lập và đồng nhất phiên bản; dữ liệu
được tách khỏi container bằng named volume.

**Điểm đánh đổi:** Đây không phải managed HA database. Vì thế cần healthcheck,
persistent volume, backup local và off-site, cùng quy trình restore rõ ràng.

---

## 4. Docker và bảo mật runtime

### Q-OPS-06 — Deploy container mới có làm mất database không?

**Trả lời ngắn:** Không. `deploy.sh` chỉ recreate app/nginx và sau migration mới
recreate queue/scheduler. DB/Redis không bị `down`, volume không bị xóa.

**Rào chắn:** Không dùng `docker compose down -v`, không dùng `--volumes`, không
build image trên production.

### Q-OPS-07 — Vì sao không build code trực tiếp trên server?

**Trả lời ngắn:** CI tạo một immutable image đã qua test và gắn commit SHA.
Production chỉ pull đúng artifact đó, giảm sai lệch môi trường và giúp rollback
về SHA cũ.

### Q-OPS-08 — Vì sao chỉ nginx công khai port?

**Trả lời ngắn:** Client chỉ cần HTTP/HTTPS. PostgreSQL và Redis chỉ giao tiếp
trên Docker network nội bộ; không publish 5432/6379 nên giảm bề mặt tấn công.

### Q-OPS-09 — Tại sao `.env` mode 600?

**Trả lời ngắn:** File chứa secret DB, SMTP, payment và dịch vụ ngoài. Mode 600
giới hạn đọc/ghi cho chủ sở hữu `deploy`; tài khoản admin khác không nên đọc
trực tiếp.

### Q-OPS-10 — Docker group có an toàn tuyệt đối không?

**Trả lời ngắn:** Không. Thành viên docker group gần tương đương root vì có thể
mount host filesystem. Vì vậy chỉ tài khoản `deploy` giữ quyền này, SSH dùng key
riêng và không chia sẻ.

### Redis có phải dữ liệu disposable hoàn toàn không?

**Trả lời ngắn:** Không hoàn toàn. Production dùng Redis cho cache, session,
lock/budget và token staging ngắn hạn; Redis bật AOF trên named volume. Queue
chính dùng PostgreSQL nên mất Redis không xóa job đang chờ hoặc dữ liệu nghiệp
vụ, nhưng có thể làm người dùng phải đăng nhập lại và mất cache/token tạm. Chưa
có drill corrupt Redis volume; PostgreSQL vẫn là source of truth.

---

## 5. CI/CD và migration

### Q-OPS-11 — Pipeline có những gate nào?

**Trả lời ngắn:** Ba job tuần tự: test, build, deploy. Test fail thì không build;
build fail thì không deploy. Image có tag commit SHA và `latest`.

### Q-OPS-12 — Vì sao vẫn cần tag SHA khi đã có `latest`?

**Trả lời ngắn:** `latest` là con trỏ thay đổi; SHA là định danh bất biến giúp
truy vết release và rollback chính xác.

### Q-OPS-13 — Migration production được tự động hóa an toàn như thế nào?

**Trả lời ngắn:** Deploy dừng queue/scheduler, chạy migration bằng image mới
trong một release container duy nhất, rồi mới đổi HTTP app và bật worker. Nếu
migration lỗi, pipeline dừng trong khi app cũ vẫn phục vụ.

**Câu hỏi xoáy:** Vì sao không chạy migration trong entrypoint?

**Đáp:** App, queue và scheduler có thể khởi động đồng thời; để mỗi entrypoint
tự migrate sẽ tạo nhiều runner và race. Release step tạo đúng một runner, hiện
lỗi rõ trong Actions và giữ thứ tự migration → app healthy → cache → workers.

### Q-OPS-14 — Vì sao dừng queue/scheduler trước migration?

**Trả lời ngắn:** Image mới có thể chứa job phụ thuộc schema mới. Nếu worker chạy
trước migration, job có thể lỗi hoặc ghi dữ liệu không tương thích.

### Q-OPS-15 — Pipeline tự động có đủ bảo đảm migration an toàn không?

**Trả lời ngắn:** Không. Migration vẫn phải được review, tương thích PostgreSQL,
backward-compatible, idempotent và có backup. Release lớn hoặc phá hủy dữ liệu
cần kiểm tra/backup bổ sung trước khi push.

### Q-OPS-16 — Sự cố exit 137 trước đây có phải thiếu RAM?

**Trả lời ngắn:** Không. VM còn nhiều RAM và container không có
`OOMKilled=true`. Nguyên nhân là nhiều container cùng ghi Laravel
`bootstrap/cache` trong lúc startup/deploy, tạo cache race.

**Cách sửa:** Entrypoint không còn cache; deploy chờ PHP-FPM healthy rồi cache
một lần; queue/scheduler được start sau.

---

## 6. HTTPS và domain

### Q-OPS-17 — Luồng HTTPS đi như thế nào?

**Trả lời ngắn:** DNS trỏ `api.nestify.asia` vào static IP. nginx nhận 443, dùng
certificate Let's Encrypt rồi proxy FastCGI vào PHP-FPM. Port 80 trả 301 sang
HTTPS.

### Q-OPS-18 — Certificate tự gia hạn ra sao khi nginx ở container?

**Trả lời ngắn:** Certbot chạy trên host bằng webroot dùng chung với nginx.
Systemd timer thử gia hạn hai lần/ngày; deploy hook reload nginx sau khi cert đổi.

### Q-OPS-19 — Bằng chứng HTTPS hoạt động?

**Trả lời ngắn:** HTTP trả 301, HTTPS health trả 200, `openssl x509` cho đúng CN
`api.nestify.asia`, và `certbot renew --dry-run` đã thành công.

---

## 7. Vertex AI và embedding

### Q-OPS-20 — Ứng dụng xác thực Vertex AI bằng gì?

**Trả lời ngắn:** Application Default Credentials từ metadata server của VM.
Không dùng API key hoặc file JSON service-account trong production.

### Q-OPS-21 — Vì sao ADC tốt hơn JSON key?

**Trả lời ngắn:** Không có private key dài hạn để lưu, copy hoặc rotate trong
repo/server. Metadata cấp short-lived token gắn với IAM của VM service account.

### Q-OPS-22 — Làm sao chứng minh Vertex hoạt động?

**Trả lời ngắn:** Metadata trả đúng service account và scope cloud-platform;
runtime gọi `gemini-embedding-001` thành công và trả vector đúng 1536 chiều.

### Q-OPS-23 — Vì sao sửa `.env` rồi `config:clear` vẫn thấy project cũ?

**Trả lời ngắn:** Compose `env_file` được inject khi tạo container. Xóa cache
Laravel không thay môi trường của process/container hiện tại; phải recreate
container rồi build lại config cache.

### Q-OPS-24 — Thêm sản phẩm mới có tự embedding không?

**Trả lời ngắn:** Có nếu tạo qua Eloquent/application flow. `ProductObserver`
ghi outbox event; scheduler chạy `process:outbox` mỗi phút; handler gọi Vertex
và upsert embedding.

**Ngoại lệ:** Insert/update SQL thô bỏ qua Eloquent observer thì không tạo
outbox event. Update product chỉ trigger khi đổi `name`, `description` hoặc
`attributes`.

---

## 8. Backup, retention và recovery

### Q-OPS-25 — Backup chạy khi nào và lưu ở đâu?

**Trả lời ngắn:** Cron chạy 02:00 Asia/Ho_Chi_Minh mỗi ngày. Dump custom-format
được giữ local 7 ngày và upload vào private GCS bucket dưới `postgresql/`.

### Q-OPS-26 — Vì sao cần cả local và GCS?

**Trả lời ngắn:** Local restore nhanh; GCS bảo vệ khi VM hoặc disk bị mất. Chỉ
backup cùng VM vẫn là single point of failure.

### Q-OPS-27 — Vì sao dùng `pg_dump -Fc`?

**Trả lời ngắn:** Custom format hỗ trợ `pg_restore`, xem danh mục, chọn object và
phục hồi linh hoạt hơn SQL text; file cũng phù hợp cho kiểm tra archive.

### Q-OPS-28 — Làm sao tránh coi file dump dở là backup tốt?

**Trả lời ngắn:** Script ghi vào `.partial`, bật `set -euo pipefail`, kiểm file
khác rỗng rồi atomic rename sang `.dump`. Upload fail khiến script fail và local
dump vẫn còn.

### Q-OPS-29 — Retention cụ thể?

**Trả lời ngắn:** Local 7 ngày; GCS lifecycle xóa live object sau 30 ngày; Soft
Delete giữ object đã xóa thêm 7 ngày.

### Q-OPS-30 — Vì sao VM có Creator + Viewer nhưng không có Delete?

**Trả lời ngắn:** `gcloud storage cp` cần kiểm tra object đích nên cần Viewer;
Creator cho phép upload. Không cấp Delete giúp credential VM bị lộ khó xóa lịch
sử backup. Lifecycle của bucket chịu trách nhiệm retention.

### Q-OPS-31 — Đã kiểm chứng backup bằng cách nào?

**Trả lời ngắn:** Ba lớp:

1. upload trả `Completed files 1/1`;
2. `pg_restore --list` đọc được table/FK/constraint;
3. SHA-256 của local dump và stream đọc từ GCS giống hệt nhau.

### Q-OPS-32 — Backup thành công có đồng nghĩa restore chắc chắn thành công?

**Trả lời ngắn:** Không. `pg_restore --list` và checksum chỉ chứng minh archive
đọc được ở mức danh mục và truyền nguyên vẹn. Nhóm chưa restore vào database tạm
cô lập rồi chạy smoke test, nên chưa chứng minh recovery end-to-end hoặc RTO/RPO.
Không thử restore trực tiếp lên production.

### Q-OPS-33 — Nếu migration làm hỏng schema thì xử lý thế nào?

**Trả lời ngắn:** Dừng traffic ghi và worker, giữ hiện trạng để điều tra, chọn
dump trước migration, validate archive, ưu tiên restore vào DB tạm, rollback
image về SHA tương thích rồi mới thực hiện recovery production có phê duyệt.

---

## 9. Observability và giới hạn hiện tại

### Q-OPS-34 — Kiểm tra production nhanh bằng gì?

**Trả lời ngắn:** Compose `ps`, log app/queue/scheduler, shallow health endpoint,
deep health khi cần, certbot timer, cron log và danh sách GCS object.

### Q-OPS-35 — Những single point of failure còn lại?

**Trả lời ngắn:** Một VM, một PostgreSQL container, một Redis container, một
queue worker và một scheduler. Backup tạo bản sao dữ liệu nhưng chưa được chứng
minh bằng restore drill; dù restore thành công cũng không tạo high availability.

### Q-OPS-36 — Hướng nâng cấp khi có tải thật?

**Trả lời ngắn:** Ưu tiên theo bằng chứng đo:

1. monitoring/alerting và restore drill định kỳ;
2. managed PostgreSQL hoặc replica;
3. tách stateful service khỏi VM;
4. nhiều app/queue instance sau load balancer;
5. rolling/blue-green deploy;
6. autoscaling/orchestrator khi tải và đội vận hành biện minh được độ phức tạp.

---

## 10. Checklist trước buổi phản biện

- Nói được kiến trúc trong 60 giây mà không đọc lệnh.
- Phân biệt image, container và named volume.
- Giải thích vì sao migration chạy trong release container, không chạy trong entrypoint.
- Nêu được rollback code khác restore database.
- Giải thích ADC + IAM + access scope là ba khái niệm khác nhau.
- Nêu retention: local 7, GCS 30, Soft Delete thêm 7.
- Nêu ba bằng chứng backup: upload, `pg_restore --list`, SHA-256.
- Thừa nhận single-VM không phải HA và đưa roadmap hợp lý.
- Không đọc hoặc trình chiếu live secret trong `.env`.
