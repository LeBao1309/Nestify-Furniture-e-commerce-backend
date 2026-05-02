# BE Nestify — Todo

Thư mục này chứa task file cho từng domain của backend. Mỗi file là 1 domain độc lập với checklist layer-by-layer.

**Đọc `00-coding-standards.md` TRƯỚC** — chứa toàn bộ pattern, anti-pattern, và Web vs API comparison.

---

## Priority order (thứ tự thực hiện)

```
01-foundation   → Migrations + Models + RBAC (unblocks tất cả)
02-auth         → Auth endpoints (unblocks authenticated routes)
03-catalog      → Products + Categories (FE cần sớm nhất)
04-cart         → Cart & items (phụ thuộc catalog)
05-order        → Orders + Shipping (phụ thuộc cart)
06-payment      → Payments + Webhooks (phụ thuộc order)
07-voucher      → Vouchers (song song với payment)
08-review       → Reviews (phụ thuộc order)
09-room-planner → 3D Scenes (phụ thuộc catalog)
10-ai-rag       → Chatbot + Embeddings (phụ thuộc catalog + foundation)
11-admin        → Admin endpoints (phụ thuộc tất cả)
12-wishlist     → Wishlist CRUD + moveToCart (phụ thuộc catalog + cart)
13-address      → Address CRUD + setDefault (phụ thuộc auth)
```

---

## Domain map

| Domain file | Tables | Endpoints |
|---|---|---|
| 01-foundation | tất cả 22 tables | — |
| 02-auth | `users`, `roles`, `permissions`, `role_permission`, `user_role` | `/api/auth/*` |
| 03-catalog | `categories`, `products`, `product_variants`, `product_media` | `/api/products`, `/api/categories` |
| 04-cart | `carts`, `cart_items` | `/api/cart/*` |
| 05-order | `orders`, `order_items`, `order_shipping_addresses` | `/api/orders/*` |
| 06-payment | `payments` | `/api/webhooks/payment/*` |
| 07-voucher | `vouchers`, `voucher_usages` | `/api/admin/vouchers` |
| 08-review | `reviews`, `review_comments` | `/api/products/{id}/reviews` |
| 09-room-planner | `room_scenes`, `room_scene_items` | `/api/room-scenes/*` |
| 10-ai-rag | `outbox_events`, `embeddings` | `/api/ai/chat` |
| 11-admin | — | `/api/admin/*` (tổng hợp) |
| 12-wishlist | `wishlists`, `wishlist_items` | `/api/wishlist/*` |
| 13-address | `addresses` | `/api/addresses/*` |

---

## Glossary

| Thuật ngữ | Giải thích |
|---|---|
| **DTO** (Data Transfer Object) | Class typed để truyền data giữa layers. Thay thế `$request->all()`. Không chứa logic. |
| **Service** | Class chứa business logic của 1 domain. Orchestrate Models + Actions. Không biết HTTP. |
| **Action** | Class single-purpose, reusable giữa nhiều Service. Ví dụ: `ReserveInventory`, `ApplyVoucher`. |
| **JsonResource** | Class transform Eloquent Model → JSON shape. FE team phụ thuộc vào output của class này. |
| **FormRequest** | Class validate + authorize HTTP request trước khi vào Controller. |
| **Observer** | Class lắng nghe Eloquent model events (created, updated). Dùng để write outbox. |
| **Outbox** | Pattern ghi side-effect vào DB cùng transaction với entity change. Worker xử lý sau. |
| **Sanctum** | Package auth của Laravel. Dùng Personal Access Token (Bearer token) cho API. |

---

## Quy tắc chung (áp dụng tất cả domains)

1. `JsonResource` là return type duy nhất từ Controller — không return array hay `$model->toArray()`
2. Controller chỉ làm 3 việc: nhận FormRequest → gọi Service → return Resource
3. `try/catch` trong Controller bắt đúng exception type, map sang đúng error code
4. Feature test assert JSON shape, không chỉ HTTP status
5. Service wrap DB transaction, không phải Controller
