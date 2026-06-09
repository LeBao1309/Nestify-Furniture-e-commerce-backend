# Hướng dẫn tích hợp Rich Text Editor (Description Sản phẩm) cho Frontend

Tài liệu này cung cấp hướng dẫn chi tiết cho team Frontend để triển khai chức năng soạn thảo mô tả sản phẩm (Product Description) dưới dạng Rich Text (văn bản phong phú), hỗ trợ chèn hình ảnh, video, định dạng HTML để tối ưu SEO.

## 1. Khả năng hỗ trợ từ Backend

- **Cơ sở dữ liệu**: Trường `description` trong bảng `products` được thiết kế với kiểu dữ liệu `TEXT`, hỗ trợ lưu trữ nội dung HTML dài.
- **API Validation**: Các API tạo (`POST /api/admin/products`) và cập nhật (`PATCH /api/admin/products/{id}`) sản phẩm chấp nhận `description` là chuỗi văn bản thuần túy hoặc chuỗi HTML. Backend **không** tự động loại bỏ các thẻ HTML để FE có thể tự do gửi HTML từ Rich Text Editor.
- **Endpoint hỗ trợ Upload (Cloudinary)**: Backend cung cấp endpoint `POST /api/media/sign` để FE lấy chữ ký (signature) tải file trực tiếp lên Cloudinary.

## 2. Khuyến nghị Thư viện Editor cho Frontend

Team FE có thể chọn một trong các thư viện Rich Text Editor phổ biến hỗ trợ tốt việc chèn Media:
- **CKEditor 5**: Rất mạnh mẽ, có plugin xử lý image upload chuyên nghiệp.
- **TinyMCE**: Đầy đủ tính năng, dễ tùy biến.
- **Quill.js**: Nhẹ nhàng, mã nguồn mở, dễ dàng tích hợp custom image handler.

## 3. Quy trình Upload Media (Hình ảnh / Video) trong Editor

Để tối ưu hiệu suất và không làm nặng server BE, hình ảnh/video chèn vào trong bài viết (description) nên được upload **trực tiếp từ Browser lên Cloudinary**, sau đó lấy URL trả về để chèn vào mã HTML.

### Quy trình (Direct Upload):

1. **Người dùng** chọn hình ảnh/video để chèn vào Editor.
2. **Frontend** gọi API Backend để lấy chữ ký bảo mật:
   - **Endpoint**: `POST /api/media/sign` (Yêu cầu Authentication Token)
   - **Body (JSON)**:
     ```json
     {
       "timestamp": 1718000000, // Thời gian hiện tại (Unix timestamp)
       "folder": "furniture/products/descriptions" // (Tùy chọn) Thư mục lưu trên Cloudinary
     }
     ```
   - **Response Backend**:
     ```json
     {
       "data": {
         "signature": "ab12cd34ef...",
         "api_key": "YOUR_CLOUDINARY_API_KEY",
         "cloud_name": "YOUR_CLOUD_NAME",
         "timestamp": 1718000000
       }
     }
     ```
3. **Frontend** sử dụng các thông tin trên để gọi trực tiếp API của Cloudinary:
   - **Endpoint**: `POST https://api.cloudinary.com/v1_1/{cloud_name}/image/upload` (hoặc `/video/upload`)
   - **FormData**:
     - `file`: (File object)
     - `api_key`: (từ bước 2)
     - `timestamp`: (từ bước 2)
     - `signature`: (từ bước 2)
     - `folder`: "furniture/products/descriptions" (nếu có truyền ở bước 2)
4. **Cloudinary** trả về thông tin file (bao gồm `secure_url`).
5. **Frontend** lấy `secure_url` và chèn thẻ `<img>` hoặc `<video>` vào nội dung của Editor.

## 4. Tối ưu SEO cho Description

Khi render HTML hoặc thiết lập Editor, FE cần lưu ý các yếu tố SEO:

- **Thẻ Semantic**: Đảm bảo Editor sinh ra các thẻ `<p>`, `<h2>`, `<h3>` chuẩn xác thay vì dùng CSS để làm to chữ.
- **Thẻ In Đậm / In Nghiêng**: Sử dụng `<strong>` và `<em>` thay vì `<b>` và `<i>`.
- **Thuộc tính Alt cho Hình ảnh**:
  - Khi người dùng chèn ảnh, Editor **bắt buộc hoặc khuyến khích** người dùng nhập đoạn text mô tả ảnh.
  - Mã HTML sinh ra phải có dạng: `<img src="..." alt="Mô tả hình ảnh chứa từ khóa SEO" />`.
- **Lazy Loading**: (Xử lý lúc render FE cho khách hàng) Nên thêm thuộc tính `loading="lazy"` vào các thẻ `<img>` và `<video>` nằm trong chuỗi HTML description trước khi hiển thị lên trình duyệt để tăng tốc độ tải trang.

## 5. Security (XSS)

- Vì Backend lưu trữ nguyên bản chuỗi HTML được gửi lên, Frontend **phải chịu trách nhiệm** làm sạch (sanitize) chuỗi HTML trước khi hiển thị (render) trên trang của Khách hàng để phòng chống tấn công XSS.
- **Khuyến nghị**: Sử dụng các thư viện như `DOMPurify` trên Frontend trước khi dùng `dangerouslySetInnerHTML` (React) hoặc `v-html` (Vue).

---
> [!TIP]
> **FE Team Note**: Việc sử dụng Direct Upload lên Cloudinary giúp giảm tải băng thông cho máy chủ Backend và tăng tốc độ tải file đáng kể cho người dùng.
