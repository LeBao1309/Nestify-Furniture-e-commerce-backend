# Nestify Backend — AI Agent Guide

Laravel 13 + PostgreSQL 16 (pgvector) API. Distinguishing features: **3D Room Planner** + **AI Chatbot RAG**.

## Bắt đầu ở đây
- **Index tài liệu:** `docs/README.md` (đọc trước; teammate mới đọc `docs/14-workflows.md`).
- **Bộ nhớ AI nội bộ + quy ước:** `docs/internal/AI_CONTEXT.md`.
- **Hợp đồng API cho FE:** `docs/FE_AI_CONTEXT.md`.

## Hub cross-repo (một cấp lên trên)
Repo này là 1 nửa của workspace `Do-An-Tot-Nghiep/`. Bản đồ context cross-repo + bộ subagent nằm ở
`../AGENTS.md` (workspace hub). Cần đụng cả BE lẫn FE → điều phối từ hub.

## Rào chắn cứng
- **Không commit** cho tới khi user yêu cầu.
- Production migration chạy tự động trong `scripts/deploy.sh`; migration phải
  backward-compatible và idempotent. Agent không tự chạy lệnh trực tiếp trên prod.
- **`cloudinary_id` không bao giờ serialize.** Lỗi validation dùng envelope `error.details.fields.<field>`.
- Test chạy trong Docker sqlite (xem `docs/07-testing.md`).
- Chỉ customer mua được hàng; gate staff bằng `isStaff`.
