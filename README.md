# BigSix — TTCN_A6ZGUN

Website tìm kiếm và quản lý phòng trọ. Sinh viên: **Lê Văn Đạt** —
**DH52200472**, lớp **D22-TH02**. Giảng viên hướng dẫn: **ThS. Dương Văn Đeo**.

## Cấu trúc

- `backend/`: Laravel 10, Sanctum, API, migration và kiểm tra tích hợp.
- `frontend/`: React 18, React Router, Axios và Leaflet.
- `sql_bigsix_ttcn.sql`: 8 bảng theo mã nguồn và 3 tài khoản phát triển.
- `vercel.json`: cấu hình build frontend từ thư mục gốc.

## Cài đặt backend

Yêu cầu PHP tương thích Laravel 10 (tối thiểu 8.1), Composer và MySQL.

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Điền `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` trong
`.env`. Tạo database `sql_bigsix_ttcn`, sau đó chọn **một** cách:

1. Import `sql_bigsix_ttcn.sql` vào database trống; hoặc
2. Chạy `php artisan migrate --seed` trên database trống.

Không chạy seed lại sau khi đã import dữ liệu mẫu.

```powershell
php artisan config:clear
php artisan serve
```

API mặc định: `http://127.0.0.1:8000/api`. Cấu hình `MAIL_*` để gửi OTP thật.
Job gửi mã chạy `sync`, không cần queue worker. Cloudinary là tùy chọn;
nếu chưa cấu hình, ảnh được lưu cục bộ.

## Cài đặt frontend

Từ thư mục gốc dự án:

```powershell
cd frontend
npm.cmd ci
```

Tạo `frontend/.env.local` với:

```dotenv
REACT_APP_API_URL=http://127.0.0.1:8000/api
```

```powershell
npm.cmd start
```

Khi deploy Vercel, đặt `REACT_APP_API_URL` bằng URL backend Render đang hoạt
động, có hậu tố `/api`, rồi build/redeploy frontend. Đặt `FRONTEND_URL` trên
backend khớp domain frontend. Các khóa database, SMTP và Cloudinary được cấu
hình trên dịch vụ hosting, không commit vào repository.

## Tài khoản phát triển

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Admin | admin@bigsix.com | password |
| Chủ trọ | saler@bigsix.com | password |
| Người thuê | user@bigsix.com | password |

Đổi mật khẩu trước khi dùng ngoài môi trường phát triển.

## Kiểm tra

```powershell
# Từ thư mục gốc; cần MySQL đang chạy và quyền tạo/xóa database thử
php backend/tests/check_functions.php

cd frontend
npm.cmd test -- --watchAll=false --runInBand
npm.cmd run build
```

Kiểm tra backend sử dụng database tạm riêng, được xóa sau khi chạy. Email,
dịch vụ ảnh và bản đồ được giả lập trong kiểm tra tự động.

Chi tiết API và cấu hình nằm trong `backend/README.md`.
