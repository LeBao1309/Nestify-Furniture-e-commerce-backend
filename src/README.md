# Nestify Backend Application

Laravel API cho hệ thống thương mại nội thất Nestify. Thư mục này chứa mã ứng dụng; hạ tầng Docker,
script triển khai và tài liệu dự án nằm ở thư mục cha.

## Chạy local bằng Docker

Từ thư mục gốc của backend:

```bash
cp src/.env.example src/.env
make build
make up
make install
```

`src/.env.example` là template biến môi trường duy nhất của backend. Laravel đọc `src/.env` khi chạy
local; production sử dụng `/opt/nestify/.env` được tạo từ cùng template và điền bằng secret thật.

## Các thư mục chính

```text
app/        HTTP, nghiệp vụ, model và dịch vụ tích hợp
config/     Cấu hình Laravel và dịch vụ ngoài
database/   Migration, factory và seeder
routes/     REST API và health endpoints
tests/      Unit và feature tests
```

Tài liệu bắt đầu tại [`../docs/README.md`](../docs/README.md). Hợp đồng dành cho frontend nằm tại
[`../docs/FE_AI_CONTEXT.md`](../docs/FE_AI_CONTEXT.md).
