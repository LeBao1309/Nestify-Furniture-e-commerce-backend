# KỊCH BẢN THUYẾT TRÌNH NESTIFY THEO SLIDE MỚI

Kịch bản này bám theo đúng thứ tự 32 trang trong `../../Nestify.pdf`. Phần lời nói được viết để bổ sung cho hình ảnh trên slide, không đọc lại toàn bộ chữ đang hiển thị. Với tốc độ nói vừa phải, thời lượng dự kiến khoảng 15–18 phút, chưa gồm demo và phản biện.

## Phân chia phần trình bày

| Người trình bày | Slide | Nội dung chính | Thời lượng dự kiến |
|---|---:|---|---:|
| Võ Thành Công | 1–6 | Mở đầu, bài toán, giải pháp và phạm vi | 2,5–3 phút |
| Huỳnh Văn Tài | 7–11 | Use Case, ERD tổng quan và Identity | 2–2,5 phút |
| Trần Đặng Chính Phước | 12–16 | Product/Variant, Order, ERD mở rộng và phạm vi giao diện | 2,5–3 phút |
| Lê Thành Vinh | 17–23 | Cá nhân hóa, storefront, kiến trúc, AI Chat và Room Planner | 3–3,5 phút |
| Lê Quang Gia Bảo | 24–27 | Order, bảo vệ giao dịch, kiểm thử và triển khai | 2,5–3 phút |
| Lê Kiến Tấn | 28–32 | Giới hạn, hướng phát triển, phân công và kết luận | 2–2,5 phút |

**Nguyên tắc chia:** mỗi người nói trọn một cụm nội dung; không đổi người ở giữa một luồng nghiệp vụ. Thời lượng chỉ là mốc luyện tập, không cần đọc ra khi bảo vệ.

---

## Phần 1 — Võ Thành Công: Mở đầu, bài toán và giải pháp

## Slide 1 — Trang bìa

> Kính thưa thầy và quý hội đồng. Nhóm em xin trình bày đồ án tốt nghiệp Nestify — website kinh doanh sản phẩm nội thất. Đồ án được thực hiện dưới sự hướng dẫn của thầy Trần Bá Hộ bởi sáu thành viên của lớp WD20306. Trong phần trình bày hôm nay, nhóm em sẽ tập trung vào bài toán khách hàng gặp phải, cách hệ thống được thiết kế để giải quyết bài toán đó, và những kết quả nhóm đã hiện thực được.

**Chuyển ý:** Trước tiên, em xin giới thiệu ngắn gọn cấu trúc của phần trình bày.

## Slide 2 — Nội dung trình bày

> Bài trình bày gồm năm phần. Đầu tiên là bài toán và giải pháp. Tiếp theo, nhóm em trình bày Use Case và mô hình dữ liệu. Phần thứ ba đi vào thiết kế và cách hiện thực hệ thống. Sau đó là các chức năng nổi bật, giao dịch, kiểm thử và triển khai. Cuối cùng, nhóm em trình bày những giới hạn hiện tại và hướng phát triển.

**Chuyển ý:** Để hiểu lý do Nestify được xây dựng, trước hết cần nhìn vào khó khăn khi mua nội thất trực tuyến.

## Slide 3 — Chuyển phần: Bài toán và giải pháp

> Phần đầu tiên là bài toán thực tế và định hướng giải pháp của Nestify.

## Slide 4 — Ba câu hỏi trước khi mua

> Khi mua nội thất trực tuyến, khách hàng thường có ba câu hỏi. Thứ nhất, sản phẩm có vừa với căn phòng hay không. Thứ hai, màu sắc và phong cách có phù hợp với không gian hiện tại hay không. Thứ ba, khách hàng có đủ cơ sở để tin rằng mình đang lựa chọn đúng hay không. Nếu lựa chọn sai, khách hàng không chỉ mất tiền mà còn phát sinh chi phí vận chuyển, đổi trả và sắp xếp lại. Vì vậy, vấn đề cốt lõi không phải là thiếu sản phẩm, mà là thiếu sự chắc chắn trước khi quyết định.

**Chuyển ý:** Nestify được xây dựng để giảm chính sự bất định này.

## Slide 5 — Nestify giải quyết điều gì?

> Nestify tổ chức hành trình thành ba bước. Khách hàng khám phá đúng sản phẩm và biến thể, sau đó thấy trước sản phẩm thông qua thông tin có nguồn, AI và phòng 3D, rồi mới đưa ra quyết định mua. Điểm quan trọng là hệ thống không lựa chọn thay khách hàng. Nestify chỉ cung cấp thêm ngữ cảnh để khách hàng tự đưa ra một quyết định có cơ sở hơn.

**Chuyển ý:** Từ định hướng đó, nhóm em xác định phạm vi đồ án theo ba nhóm chính.

## Slide 6 — Mục tiêu và phạm vi

> Nhóm thứ nhất là trải nghiệm mua sắm, gồm catalog, tìm kiếm, biến thể, wishlist, giỏ hàng, voucher, checkout, đơn hàng và đánh giá. Nhóm thứ hai là hỗ trợ quyết định bằng Room Planner 3D, trợ lý AI có nguồn và cá nhân hóa hành trình. Nhóm thứ ba là quản trị và vận hành, gồm chuẩn bị dữ liệu sản phẩm, media, model 3D, đơn hàng, người dùng và phân quyền. Trong phạm vi hiện tại, nhóm em tập trung vào website thích ứng; chưa mở rộng sang ứng dụng mobile native hoặc hệ thống phân tích kinh doanh chuyên sâu.

**Chuyển người:** Tiếp theo, bạn Huỳnh Văn Tài sẽ trình bày cách nhóm chuyển các yêu cầu này thành Use Case và mô hình dữ liệu.

## Phần 2 — Huỳnh Văn Tài: Use Case và dữ liệu người dùng

## Slide 7 — Chuyển phần: Use Case và ERD

> Phần tiếp theo trình bày ai sử dụng hệ thống, họ thực hiện những nghiệp vụ nào và dữ liệu nào bảo đảm cho các nghiệp vụ đó.

## Slide 8 — Use Case khách hàng

> Với khách hàng, luồng chính bắt đầu từ xem danh mục, xem chi tiết, chọn đúng variant, thêm vào giỏ, đặt hàng, thanh toán, theo dõi và cuối cùng là đánh giá sản phẩm đã mua. AI Chatbot và Room Planner là hai nhánh hỗ trợ quyết định: khách hàng có thể hỏi thêm thông tin hoặc thử sản phẩm trong phòng trước khi mua. Hai tính năng này không phải bước bắt buộc của checkout, vì người dùng vẫn có thể mua hàng theo luồng thương mại điện tử thông thường.

**Chuyển ý:** Để luồng khách hàng hoạt động chính xác, phía quản trị phải chuẩn bị dữ liệu trước.

## Slide 9 — Use Case quản trị

> Ở phía quản trị, dữ liệu được chuẩn bị theo chuỗi từ danh mục, sản phẩm, variant, media và model 3D trước khi được công khai trên storefront. Sau khi sản phẩm được bán, quản trị viên tiếp tục theo dõi đơn hàng, voucher, review và người dùng. Hệ thống có vai trò và quyền để nhân viên chỉ thực hiện đúng phạm vi được giao, đồng thời ghi audit log cho các thao tác quan trọng.

**Chuyển ý:** Các Use Case này được bảo đảm bởi một mô hình dữ liệu chung.

## Slide 10 — ERD tổng quan

> ERD của Nestify có thể hiểu theo ba nhóm dữ liệu. Identity trả lời ai đang sử dụng hệ thống. Possibility mô tả khách hàng có thể lựa chọn sản phẩm và biến thể nào. Commitment ghi nhận điều khách hàng đã cam kết mua thông qua giỏ hàng, đơn hàng, chi tiết đơn và thanh toán. Room Planner, RAG và Audit là những nhánh mở rộng nhưng vẫn liên kết với dữ liệu chung, chứ không tạo thành các hệ thống tách rời.

**Chuyển ý:** Trước hết là nhóm dữ liệu xác định người dùng và quyền truy cập.

## Slide 11 — ERD Identity

> Bảng users lưu tài khoản và trạng thái người dùng. Một người dùng có thể có nhiều địa chỉ giao hàng. Quyền quản trị không được gắn cứng trực tiếp vào tài khoản mà đi qua roles, permissions và hai bảng liên kết. Cách tổ chức này giúp hệ thống phân quyền linh hoạt hơn, đồng thời backend vẫn kiểm tra quyền sở hữu để người dùng không thể truy cập địa chỉ, đơn hàng hoặc phòng của người khác.

**Chuyển người:** Tiếp theo, bạn Trần Đặng Chính Phước sẽ trình bày dữ liệu sản phẩm, giao dịch và cách các yêu cầu này được chuyển thành hệ thống giao diện.

## Phần 3 — Trần Đặng Chính Phước: Dữ liệu sản phẩm, giao dịch và giao diện

## Slide 12 — ERD Product và Variant

> Category dùng để phân loại, Product mô tả một dòng sản phẩm, còn Product Variant mới là đơn vị bán thực tế. Variant giữ SKU, giá, tồn kho và tổ hợp lựa chọn cụ thể. Media hoặc model 3D có thể dùng chung cho sản phẩm hoặc gắn với một variant. Vì vậy, khi khách hàng đổi màu hay kích thước, hệ thống phải đồng bộ lại đúng giá, tồn kho và hình ảnh của variant đó.

**Chuyển ý:** Sau khi khách chọn variant, dữ liệu giao dịch phải lưu lại chính xác lựa chọn tại thời điểm mua.

## Slide 13 — ERD Order và Payment

> Giỏ hàng chỉ thể hiện ý định mua và chưa giữ chỗ tồn kho. Khi tạo đơn, Order Item lưu snapshot của variant, giá và số lượng; Order lưu snapshot địa chỉ giao hàng. Nhờ vậy, dữ liệu đơn cũ không bị thay đổi nếu sau này sản phẩm hoặc địa chỉ được chỉnh sửa. Payment ghi nhận quá trình thanh toán, nhưng trạng thái thanh toán và trạng thái xử lý đơn hàng vẫn là hai khái niệm riêng.

**Chuyển ý:** Trên nền dữ liệu này, nhóm em mở rộng thêm Room Planner, RAG và khả năng truy vết.

## Slide 14 — ERD các nhánh mở rộng

> Room Planner lưu phương án phòng và từng variant đã được đặt trong phòng. Pipeline RAG lấy dữ liệu từ sản phẩm và review đã duyệt, ghi sự kiện vào Outbox rồi tạo embedding để phục vụ truy xuất. Audit Log lưu các thao tác quản trị quan trọng. Điểm chung là cả ba nhánh đều bám vào dữ liệu sản phẩm và vận hành hiện có, nhờ đó thông tin trên storefront, phòng 3D và chatbot không bị tách rời nhau.

**Chuyển ý:** Sau phần nghiệp vụ và dữ liệu, nhóm em xin trình bày thiết kế và cách hiện thực hệ thống.

## Slide 15 — Chuyển phần: Thiết kế và hiện thực

> Phần này cho thấy các yêu cầu trong Use Case và ERD được chuyển thành giao diện và kiến trúc chạy thực tế như thế nào.

## Slide 16 — Hệ thống giao diện

> Nhóm em thiết kế 24 nhóm trang và chức năng chính, chia đều cho khu vực khách hàng và khu vực quản trị. Storefront bao phủ toàn bộ hành trình từ trang chủ đến sau mua hàng. Admin bao phủ việc chuẩn bị sản phẩm, media, model 3D, vận hành đơn hàng và phân quyền. Con số 24 ở đây là số nhóm trang theo sitemap, không phải tổng số frame Figma. Storefront được thiết kế cho desktop và mobile, còn admin ưu tiên không gian desktop.

**Chuyển người:** Tiếp theo, bạn Lê Thành Vinh sẽ trình bày lớp cá nhân hóa, giao diện mua sắm và hai chức năng hỗ trợ quyết định nổi bật.

## Phần 4 — Lê Thành Vinh: Trải nghiệm, AI Chat và Room Planner

## Slide 17 — Cá nhân hóa hành trình

> Journey Context sử dụng các tín hiệu có thể giải thích như phòng đã lưu, wishlist, sản phẩm đã xem và đơn hàng trước đó. Từ đó, hệ thống có thể nhắc người dùng tiếp tục một việc đang dang dở hoặc ưu tiên nhẹ một số sản phẩm, đồng thời nói rõ lý do gợi ý. Cơ chế này không thay đổi giá, voucher, tồn kho hoặc checkout. Người dùng cũng có thể tắt cá nhân hóa và xóa riêng lịch sử xem mà không ảnh hưởng đến phòng, wishlist hay đơn hàng.

**Chuyển ý:** Những nguyên tắc đó được thể hiện trực tiếp trên khu vực mua sắm.

## Slide 18 — Giao diện khu mua sắm

> Trên storefront, khách hàng đi từ khám phá danh mục đến chi tiết sản phẩm và chọn variant cụ thể. Bộ lọc, tìm kiếm và sắp xếp giúp thu hẹp lựa chọn; trang chi tiết cung cấp media, thông số và đánh giá; khi đổi variant, giá và tồn kho cũng thay đổi theo. Mục tiêu của giao diện không chỉ là trưng bày nhiều sản phẩm, mà là giúp khách hàng đi đến đúng một lựa chọn có thể mua.

**Chuyển ý:** Để storefront hiển thị đúng, dữ liệu sản phẩm phải được chuẩn bị có cấu trúc ở phía quản trị.

## Slide 19 — Sản phẩm được chuẩn bị trước

> Quản trị viên tạo Product, cấu hình option và variant, sau đó gắn media hoặc model 3D phù hợp. Giá, SKU và tồn kho thuộc về variant thay vì Product chung. Model 3D cần được đo và xác nhận kích thước trước khi sử dụng, vì Room Planner phải dựa trên tỷ lệ thật. Quy trình này giúp cùng một nguồn dữ liệu phục vụ catalog, checkout, Room Planner và chatbot.

**Chuyển ý:** Các giao diện này được kết nối bằng kiến trúc tổng thể sau đây.

## Slide 20 — Kiến trúc tổng thể

> Frontend React được triển khai trên Vercel và giao tiếp với backend Laravel qua HTTPS và REST API. Nginx làm reverse proxy cho backend. PostgreSQL lưu dữ liệu nghiệp vụ và vector; Redis hỗ trợ cache và bộ đếm; queue worker xử lý các tác vụ nền. Hệ thống tích hợp Cloudinary cho media, PayOS cho thanh toán, dịch vụ AI cho embedding và sinh câu trả lời, cùng Google Cloud Storage để lưu backup. Frontend và backend được triển khai độc lập nhưng dùng chung hợp đồng API.

**Chuyển ý:** Từ kiến trúc này, nhóm em xin đi vào các chức năng nổi bật và luồng giao dịch chính.

## Slide 21 — Chuyển phần: Tổng quan sản phẩm

> Phần tiếp theo tập trung vào những gì người dùng trực tiếp trải nghiệm và các cơ chế bảo đảm phía sau.

## Slide 22 — Chức năng Chatbot AI

> Chatbot của Nestify hoạt động theo mô hình RAG. Khi nhận câu hỏi, hệ thống kiểm tra phạm vi, truy xuất ngữ cảnh liên quan rồi mới cho AI tổng hợp câu trả lời và trả kèm nguồn. Nếu không có dữ liệu đủ liên quan, hệ thống trả thông báo an toàn và không gọi mô hình ngôn ngữ. Nếu câu hỏi nằm ngoài hỗ trợ mua sắm nội thất, chatbot từ chối ngắn gọn và chuyển hướng. Vì vậy, mục tiêu của chức năng này là trả lời có căn cứ, không phải trả lời mọi loại câu hỏi.

**Chuyển ý:** Bên cạnh việc hỏi thông tin, khách hàng còn có thể trực tiếp thử sản phẩm trong không gian 3D.

## Slide 23 — Chức năng Room Planner 3D

> Người dùng tạo phòng theo kích thước thực, sau đó thêm đúng variant nội thất vào phòng. Họ có thể di chuyển và xoay sản phẩm để thử nhiều phương án, rồi lưu hoặc chia sẻ một liên kết chỉ đọc. Hệ thống cảnh báo khi sản phẩm chồng lấn hoặc gặp vùng cản. Tuy nhiên, cảnh báo chỉ hỗ trợ người dùng nhận biết rủi ro chứ không chặn hoàn toàn thao tác, vì người dùng vẫn cần quyền thử và điều chỉnh phương án.

**Chuyển người:** Khi khách hàng đã chọn được sản phẩm phù hợp, hành trình chuyển sang giao dịch. Tiếp theo, bạn Lê Quang Gia Bảo sẽ trình bày luồng đơn hàng, các cơ chế bảo vệ, kiểm thử và triển khai.

## Phần 5 — Lê Quang Gia Bảo: Giao dịch, kiểm thử và triển khai

## Slide 24 — Từ giỏ hàng đến đơn hàng

> Cart là nơi khách hàng chuẩn bị lựa chọn, nhưng chưa giữ chỗ tồn kho. Khi tạo đơn, backend kiểm tra lại giá hiện tại, voucher, địa chỉ và tồn kho khả dụng. Sau đó hệ thống tạo Order và đi theo nhánh COD hoặc PayOS. Order lưu snapshot của giá, variant và địa chỉ để giữ đúng cam kết tại thời điểm mua. Với thanh toán online, trạng thái chỉ được cập nhật khi có bằng chứng xác nhận từ cổng thanh toán.

**Chuyển ý:** Để luồng này an toàn khi có nhiều yêu cầu đồng thời, nhóm em sử dụng ba cơ chế bảo vệ.

## Slide 25 — Ba cơ chế bảo vệ giao dịch

> Thứ nhất, hệ thống chống bán vượt tồn bằng cập nhật nguyên tử có điều kiện khi reserve hàng. Thứ hai, idempotency key giúp một thao tác đặt hàng bị nhấn lại hoặc retry không tạo ra nhiều đơn giống nhau. Thứ ba, webhook PayOS là nguồn xác nhận thanh toán chính, còn reconcile là phương án dự phòng khi webhook đến chậm. Các cơ chế này được đặt ở backend, nên độ tin cậy không phụ thuộc vào việc giao diện vừa hiển thị còn hàng hay thanh toán thành công.

**Chuyển ý:** Các luồng chính và nhánh lỗi này được nhóm em kiểm tra theo một ma trận chung.

## Slide 26 — Kết quả kiểm thử

> Báo cáo tài liệu hóa 120 test case đại diện cho năm nhóm: mua sắm, giao dịch, Room Planner và AI, cá nhân hóa, cùng quản trị và vận hành. Ma trận gồm kiểm thử tự động, tích hợp và thủ công, vì vậy con số 120 không đồng nghĩa với 120 automated tests của một lần chạy CI. Nhóm đặc biệt kiểm tra các nhánh rủi ro như cạnh tranh tồn kho, webhook lặp, quyền sở hữu dữ liệu, opt-out cá nhân hóa và fallback khi AI không có đủ ngữ cảnh.

**Lưu ý khi nói:** Không khẳng định “100% hệ thống đã được kiểm thử” hoặc “không còn lỗi”. Nếu hội đồng hỏi số PASS, chỉ dùng số đã được chốt trong bản báo cáo nộp cuối.

**Chuyển ý:** Sau kiểm thử, hệ thống được đóng gói và triển khai theo một quy trình có thể lặp lại.

## Slide 27 — Từ mã nguồn đến môi trường vận hành

> Backend đi qua ba bước test, build và deploy theo commit SHA để có thể truy vết đúng phiên bản. Frontend được triển khai trên Vercel và CDN; backend chạy trên Google Cloud Compute Engine; dữ liệu nằm trong PostgreSQL. Nginx cung cấp HTTPS, còn bản sao lưu được đưa lên Google Cloud Storage. Website hiện được truy cập tại tên miền nestify.asia. Cách triển khai theo commit SHA cũng giúp nhóm xác định chính xác artifact nào đang chạy khi cần kiểm tra hoặc quay lại phiên bản trước.

**Chuyển người:** Bên cạnh kết quả đạt được, nhóm em cũng xác định rõ những phần chưa hoàn thiện. Tiếp theo, bạn Lê Kiến Tấn sẽ trình bày giới hạn hiện tại và hướng phát triển.

## Phần 6 — Lê Kiến Tấn: Giới hạn, hướng phát triển và kết luận

## Slide 28 — Chuyển phần: Giới hạn và hướng phát triển

> Phần cuối trình bày các giới hạn mà nhóm đã xác nhận và hướng phát triển tương ứng, thay vì coi phiên bản hiện tại là một hệ thống đã hoàn thiện tuyệt đối.

## Slide 29 — Giới hạn hiện tại

> Room Planner hiện kiểm tra biên và va chạm chủ yếu ở client; vùng quét cửa mới dùng hộp bao và chưa hỗ trợ mặt bằng polygon tự do. Hiệu năng WebGL còn phụ thuộc thiết bị. RAG phụ thuộc chất lượng dữ liệu đã index và AI provider. Hoàn tiền PayOS còn có bước thủ công, còn Outbox chưa tự phục hồi đầy đủ nếu tiến trình dừng đột ngột. Hạ tầng hiện có một VM và một PostgreSQL nên vẫn có điểm lỗi đơn. Backup đã được kiểm tra tính toàn vẹn nhưng chưa diễn tập khôi phục định kỳ.

**Chuyển ý:** Từ các giới hạn này, nhóm em xác định sáu hướng phát triển chính.

## Slide 30 — Hướng phát triển

> Với Room Planner, nhóm em sẽ đưa thêm kiểm tra hình học về backend và hỗ trợ mặt bằng tự do. Với 3D, cần chuẩn hóa model và kiểm thử trên nhiều thiết bị hơn. Với RAG, cần xây dựng bộ câu hỏi đánh giá chất lượng truy hồi. Luồng thanh toán sẽ được tự động hóa thêm cho hoàn tiền và phục hồi Outbox. Về hạ tầng, nhóm cần diễn tập restore, bổ sung giám sát và chỉ mở rộng sang PostgreSQL managed, nhiều app instance hoặc load balancer sau khi có số liệu tải thực tế.

**Chuyển ý:** Những phần vừa trình bày là kết quả phối hợp của sáu thành viên trong nhóm.

## Slide 31 — Sáu thành viên, một sản phẩm

> Nhóm phân công theo miền nghiệp vụ nhưng phối hợp ở các điểm tích hợp. Võ Thành Công phụ trách storefront, catalog và giao diện cá nhân hóa. Huỳnh Văn Tài phụ trách auth, catalog, cart, voucher và Journey Context backend. Trần Đặng Chính Phước phụ trách admin, media, variant và kiểm thử. Lê Thành Vinh phụ trách tài khoản, AI Chat và Room Planner frontend. Lê Quang Gia Bảo phụ trách RBAC, order, payment, inventory và RAG backend. Lê Kiến Tấn phụ trách wishlist, cart, checkout, order và review. Các phần giao nhau được phối hợp thông qua hợp đồng API và kiểm thử chung.

**Chuyển ý:** Sau đây, nhóm em xin kết thúc phần trình bày và sẵn sàng cho phần demo hoặc câu hỏi của hội đồng.

## Slide 32 — Kết thúc

> Nestify kết nối dữ liệu sản phẩm, Room Planner 3D, trợ lý AI và nghiệp vụ thương mại điện tử thành một hệ thống chung. Hệ thống không quyết định thay khách hàng, mà giúp khách hàng thấy trước và đưa ra lựa chọn có cơ sở hơn. Nhóm em xin chân thành cảm ơn thầy và quý hội đồng đã lắng nghe. Nhóm em xin phép chuyển sang phần demo và trả lời câu hỏi.

---

# KỊCH BẢN DEMO THEO PHÂN CÔNG THÀNH VIÊN

## Mục tiêu và thời lượng

Phần demo kể một hành trình liên tục: **quản trị viên chuẩn bị dữ liệu → khách hàng khám phá → tìm hiểu bằng AI và phòng 3D → đưa ra quyết định mua → hệ thống ghi nhận và bảo vệ giao dịch**. Không demo theo kiểu mỗi người mở một chức năng độc lập.

Thời lượng mục tiêu là **11–12 phút**, chưa gồm câu hỏi của hội đồng.

| Thứ tự | Người demo | Phần chịu trách nhiệm được thể hiện | Thời lượng |
|---:|---|---|---:|
| 1 | Trần Đặng Chính Phước | Admin, Product, Variant, media/model 3D | 1,5 phút |
| 2 | Võ Thành Công | Storefront, catalog, chi tiết sản phẩm, cá nhân hóa phía giao diện | 1,5 phút |
| 3 | Huỳnh Văn Tài | Auth, cart, voucher và Journey Context phía backend | 1,5 phút |
| 4 | Lê Thành Vinh | Tài khoản, AI Chat và Room Planner phía frontend | 2,5 phút |
| 5 | Lê Kiến Tấn | Wishlist, cart, checkout, order và review phía frontend | 2,5 phút |
| 6 | Lê Quang Gia Bảo | RBAC, order, payment, inventory và RAG phía backend | 2 phút |

**Nguyên tắc demo:** người thao tác cũng là người nói. Người tiếp theo nhận chuột và tiếp tục trên trạng thái hiện tại; không đăng nhập, nhập dữ liệu hoặc tìm trang lại từ đầu nếu có thể chuẩn bị trước.

## Dữ liệu và cửa sổ phải chuẩn bị trước

### Tài khoản

- Một tài khoản **customer đã xác minh email**, có địa chỉ mặc định.
- Một tài khoản **admin toàn quyền**.
- Một tài khoản **nhân viên bị giới hạn quyền**, ví dụ chỉ có `manage_orders`, để chứng minh RBAC.
- Không dùng tài khoản admin để thử mua hàng vì hệ thống chỉ cho customer mua.

### Dữ liệu nghiệp vụ

- Một sản phẩm demo có tên ngắn, dễ đọc; trong kịch bản gọi là **Sản phẩm A**.
- Sản phẩm A có ít nhất hai variant khác màu hoặc kích thước, giá/tồn kho khác nhau và có ảnh tương ứng.
- Variant sẽ demo phải còn tối thiểu 3 sản phẩm và có `model_3d_url` hợp lệ để xuất hiện trong Room Planner.
- Một mã voucher hợp lệ, trong kịch bản gọi là **NESTIFY10**; nếu mã thật khác thì thay đồng bộ trong lời thoại.
- Customer có sẵn một phòng đã lưu chứa Sản phẩm A; đồng thời kiểm tra vẫn còn quota tạo/lưu phòng.
- Customer có một đơn `delivered` chứa Sản phẩm A nhưng chưa đánh giá, dùng cho phần review.
- Có sẵn một đơn PayOS đã thanh toán hoặc dữ liệu thanh toán hợp lệ để dự phòng khi cổng PayOS không ổn định.
- AI/RAG đã index Sản phẩm A và có dữ liệu thông số đủ rõ để trả lời câu hỏi demo.

### Bố trí trình duyệt

Chuẩn bị hai cửa sổ hoặc hai profile để không phải đăng xuất qua lại:

1. **Cửa sổ CUSTOMER:** đã đăng nhập customer, mở trang chủ.
2. **Cửa sổ ADMIN:** đã đăng nhập admin, mở trang sửa Sản phẩm A tại `/admin/products/{id}`.

Mở sẵn các tab nền, nhưng chỉ chuyển tab khi đến lượt:

- Admin sửa Sản phẩm A.
- Admin danh sách/chi tiết đơn hàng.
- Admin vai trò hoặc tài khoản nhân viên.
- Customer trang chủ.
- Customer phòng đã lưu.
- Customer chi tiết đơn `delivered` dùng để đánh giá.

Trước giờ bảo vệ phải chạy thử toàn bộ luồng trên đúng mạng và máy trình chiếu. Tắt extension che nội dung, tắt thông báo hệ điều hành, đặt zoom trình duyệt khoảng 90–100% và không mở DevTools trong luồng demo chính.

---

## Demo 1 — Trần Đặng Chính Phước: Chuẩn bị sản phẩm ở Admin

**Màn hình bắt đầu:** cửa sổ ADMIN, trang sửa Sản phẩm A.

### Thao tác và lời thoại

1. Mở tab **Thông tin**, chỉ nhanh tên, danh mục và trạng thái sản phẩm.

   > Trước khi một sản phẩm xuất hiện trên cửa hàng, quản trị viên phải chuẩn bị dữ liệu có cấu trúc. Đây là Sản phẩm A, đã được gắn danh mục và trạng thái bán phù hợp.

2. Chuyển sang tab **Biến thể**, chỉ hai variant và nhấn vào variant sẽ dùng trong demo.

   > Product mô tả dòng sản phẩm, còn variant mới là đơn vị bán thực tế. Mỗi variant có SKU, giá, tồn kho và tổ hợp màu hoặc kích thước riêng. Variant em chọn hiện còn **[đọc số tồn kho đang hiển thị]** sản phẩm; nhóm sẽ đối chiếu lại con số này sau khi đặt hàng.

3. Chuyển sang tab **Hình ảnh**, chỉ media và model 3D đã gắn.

   > Media có thể thay đổi theo variant. Model 3D cũng được gắn vào đúng variant và chuẩn hóa tỷ lệ để cùng dữ liệu này có thể phục vụ cả trang chi tiết lẫn Room Planner.

4. Không sửa hoặc bấm lưu trong buổi demo nếu dữ liệu đã đúng.

**Chuyển người:**

> Sau khi dữ liệu được công khai, khách hàng có thể khám phá sản phẩm trên storefront. Mời bạn Võ Thành Công tiếp tục hành trình này.

---

## Demo 2 — Võ Thành Công: Khám phá và chọn đúng variant

**Màn hình bắt đầu:** cửa sổ CUSTOMER, trang chủ.

### Thao tác và lời thoại

1. Từ trang chủ, mở một danh mục và sử dụng một bộ lọc hoặc sắp xếp để tìm Sản phẩm A.

   > Ở storefront, khách hàng có thể đi từ danh mục, tìm kiếm và bộ lọc để thu hẹp lựa chọn. Mục tiêu không phải hiển thị càng nhiều sản phẩm càng tốt, mà là giúp người dùng tìm được lựa chọn phù hợp hơn.

2. Mở chi tiết Sản phẩm A. Chọn lần lượt hai màu hoặc kích thước để làm giá, tồn kho hoặc media thay đổi.

   > Khi em đổi lựa chọn, giao diện resolve sang đúng variant. Giá, tồn kho và hình ảnh thay đổi theo SKU đang chọn, thay vì lấy một giá hoặc tồn kho chung cho toàn bộ Product.

3. Nếu khu vực **đã xem gần đây/tiếp tục hành trình** đang có dữ liệu, cuộn tới và chỉ nội dung đó. Nếu chưa có, quay về trang chủ để Journey Continuation xuất hiện sau khi lượt xem vừa được ghi nhận.

   > Lượt xem này được ghi nhận để hỗ trợ khách hàng tiếp tục hành trình. Hệ thống chỉ sử dụng tín hiệu có thể giải thích như sản phẩm đã xem, wishlist hoặc phòng đã lưu; không thay đổi giá, voucher hay điều kiện checkout.

**Không chờ lâu nếu khối cá nhân hóa chưa xuất hiện:** nói “Tín hiệu vừa được ghi nhận và sẽ được dùng cho lần tải tiếp theo”, rồi chuyển phần.

**Chuyển người:**

> Phía sau giao diện này, dữ liệu tài khoản, giỏ hàng, voucher và Journey Context được backend kiểm tra thống nhất. Mời bạn Huỳnh Văn Tài trình bày phần tiếp theo.

---

## Demo 3 — Huỳnh Văn Tài: Auth, cart, voucher và Journey Context

**Màn hình bắt đầu:** vẫn ở chi tiết Sản phẩm A, đúng variant đã chọn.

### Thao tác và lời thoại

1. Chỉ trạng thái customer đã đăng nhập; thêm variant vào giỏ và mở trang `/cart`.

   > Customer đã xác minh mới thực hiện được luồng mua. Khi thêm sản phẩm, backend không tin dữ liệu giá hay tồn kho do trình duyệt tự gửi mà xác định lại variant, quyền truy cập và số lượng hợp lệ.

2. Thay đổi số lượng một lần để chứng minh cart được cập nhật từ server.

   > Giỏ hàng được lưu theo tài khoản nên trạng thái không chỉ nằm trong trình duyệt. Tuy nhiên, cart mới thể hiện ý định mua và chưa giữ chỗ tồn kho.

3. Nhập voucher **NESTIFY10** và bấm áp dụng.

   > Ở bước này voucher chỉ được kiểm tra và tính thử mức giảm. Khi tạo đơn, backend sẽ kiểm tra lại điều kiện và consume voucher trong transaction để tránh hai yêu cầu cùng sử dụng vượt giới hạn.

4. Nếu khối Journey Context đã hiện ở trang chủ, có thể chuyển nhanh sang tab đó và chỉ lý do gợi ý. Không dành quá 15 giây.

   > Journey Context tổng hợp các tín hiệu có nguồn như lượt xem, wishlist và phòng đã lưu. Backend chỉ trả ngữ cảnh có thể giải thích; frontend không tự suy đoán sở thích khi thiếu bằng chứng.

**Chuyển người:**

> Trước khi quyết định mua, khách hàng còn có thể hỏi thêm thông tin và thử sản phẩm trong không gian 3D. Mời bạn Lê Thành Vinh tiếp tục.

---

## Demo 4 — Lê Thành Vinh: AI Chat và Room Planner 3D

### Phần A — AI Chat

1. Mở Chatbot và hỏi câu đã kiểm tra trước, ví dụ:

   **“Sản phẩm A có kích thước bao nhiêu và phù hợp với phòng khách nhỏ không?”**

2. Khi chatbot trả lời, chỉ phần nguồn tham chiếu.

   > Chatbot không trả lời từ trí nhớ chung ngay lập tức. Hệ thống truy xuất dữ liệu liên quan, sau đó AI tổng hợp câu trả lời và trả kèm nguồn để người dùng kiểm tra. Nếu không đủ ngữ cảnh, hệ thống dừng an toàn thay vì tạo một câu trả lời thiếu căn cứ.

3. Không nhập câu hỏi ngoài phạm vi trong demo chính. Chỉ nói khi cần:

   > Câu hỏi ngoài phạm vi mua sắm nội thất sẽ bị từ chối ngắn gọn để giới hạn mục đích sử dụng và chi phí AI.

### Phần B — Room Planner

1. Chuyển sang tab phòng đã lưu hoặc vào `/account/rooms`, mở phòng demo.
2. Chỉ kích thước phòng, thêm variant của Sản phẩm A từ catalog nếu phòng chưa có sẵn sản phẩm đó.
3. Di chuyển và xoay sản phẩm. Kéo sản phẩm vào vùng cản hoặc chồng lên món khác để làm xuất hiện cảnh báo, rồi đưa về vị trí hợp lý.

   > Phòng sử dụng kích thước thực theo mét và sản phẩm dùng model của đúng variant. Người dùng có thể di chuyển, xoay và thử nhiều phương án. Khi sản phẩm chồng lấn hoặc đi vào vùng cản, hệ thống cảnh báo nhưng không khóa thao tác, vì đây là công cụ hỗ trợ quyết định chứ không phải phần mềm thiết kế kỹ thuật tuyệt đối.

4. Bấm lưu nếu scene đã được chuẩn bị để lưu an toàn. Nếu có liên kết chia sẻ, mở nhanh chế độ chỉ đọc.

   > Phương án có thể được lưu theo tài khoản và chia sẻ bằng liên kết chỉ đọc. Trên thiết bị không hỗ trợ WebGL hoặc màn hình quá nhỏ, hệ thống hiển thị hướng dẫn chuyển sang thiết bị phù hợp thay vì cố tải canvas 3D.

**Chuyển người:**

> Sau khi đã xem thông tin và thử trong phòng, khách hàng chuyển từ cân nhắc sang giao dịch. Mời bạn Lê Kiến Tấn thực hiện phần mua hàng.

---

## Demo 5 — Lê Kiến Tấn: Wishlist, checkout, order và review

### Phần A — Wishlist và checkout

1. Quay lại chi tiết Sản phẩm A. Thêm đúng variant vào wishlist rồi mở `/wishlist`. Vì variant đã có trong cart từ Demo 3, chỉ chỉ ra hành động **Chuyển vào giỏ**, không bấm để tránh tăng số lượng ngoài kịch bản. Nếu nhóm quyết định làm sạch cart trước Demo 5 thì có thể bấm hành động này để đưa variant vào cart.

   > Wishlist lưu đúng variant để khách hàng theo dõi lâu dài. Khi chuyển vào giỏ, hệ thống kiểm tra lại trạng thái bán và tồn kho thay vì mặc định dữ liệu cũ vẫn còn hợp lệ.

2. Mở cart, giữ số lượng là 1, xác nhận voucher và bấm sang checkout.
3. Chọn địa chỉ mặc định và đọc nhanh phần tổng tiền.

   > Checkout tổng hợp giỏ hàng, địa chỉ, voucher và phương thức thanh toán. Các con số trên giao diện giúp khách hàng xác nhận, nhưng backend vẫn kiểm tra lại toàn bộ khi tạo Order.

4. Chọn một trong hai nhánh đã thống nhất trước buổi bảo vệ:

   - **Nhánh ổn định — COD:** chọn COD và xác nhận đặt hàng.
   - **Nhánh PayOS:** chọn PayOS, tạo phiên thanh toán và chỉ tiếp tục quét/thanh toán nếu môi trường sandbox hoặc tài khoản demo đã được kiểm tra chắc chắn.

   > Khi gửi yêu cầu, frontend giữ một Idempotency-Key cho lần checkout này. Nếu mất phản hồi và phải thử lại, hệ thống dùng lại cùng key để không tạo nhiều đơn giống nhau.

5. Mở trang chi tiết đơn vừa tạo.

   > Chi tiết đơn đọc snapshot của variant, giá và địa chỉ tại thời điểm mua. Vì vậy đơn cũ không bị thay đổi nếu sau này cửa hàng sửa tên, giá hoặc địa chỉ.

### Phần B — Review

1. Chuyển sang tab đơn `delivered` đã chuẩn bị, bấm hành động đánh giá Sản phẩm A.
2. Chọn số sao, nhập một nhận xét ngắn đã chuẩn bị và gửi.

   > Chỉ sản phẩm thuộc đơn đã giao mới đủ điều kiện đánh giá. Backend kiểm tra quyền sở hữu và điều kiện đã mua; review được công khai hay chờ duyệt tùy kết quả moderation, chứ frontend không tự gắn nhãn đã mua.

**Chuyển người:**

> Đơn hàng vừa tạo còn được bảo vệ bởi các cơ chế giao dịch, phân quyền và xử lý thanh toán ở backend. Mời bạn Lê Quang Gia Bảo kết thúc phần demo.

---

## Demo 6 — Lê Quang Gia Bảo: Bảo vệ giao dịch, inventory, payment và RBAC

**Màn hình bắt đầu:** cửa sổ ADMIN, danh sách đơn hàng.

### Thao tác và lời thoại

1. Tìm đơn vừa tạo bằng mã đơn/customer, mở chi tiết và chỉ trạng thái order, payment cùng snapshot dòng hàng.

   > Đây là cùng đơn vừa được tạo từ storefront. Trạng thái xử lý đơn và trạng thái thanh toán được lưu riêng. Với COD, đơn không cần phiên thanh toán online; với PayOS, hệ thống chỉ công nhận thanh toán sau khi webhook hoặc reconcile xác minh với cổng thanh toán, không tin tham số trên URL trả về.

2. Nếu đã chạy nhánh PayOS thành công, chỉ payment record và trạng thái xác nhận. Nếu đã chạy COD, mở tab đơn PayOS chuẩn bị sẵn trong tối đa 15 giây để minh họa.

   > Payment record giúp truy vết từng lần thanh toán. Webhook là luồng xác nhận chính; reconcile là phương án dự phòng khi webhook đến chậm.

3. Quay lại variant của Sản phẩm A và đối chiếu tồn kho với số đã đọc ở Demo 1.

   > Khi tạo đơn, backend reserve tồn kho bằng cập nhật nguyên tử có điều kiện. Vì số lượng đặt là một, tồn khả dụng đã giảm tương ứng. Nếu nhiều người cùng mua phần tồn cuối, chỉ yêu cầu thỏa điều kiện mới thành công nên hệ thống không dựa vào con số cũ trên giao diện để chống bán vượt tồn.

4. Mở phần vai trò hoặc chuyển sang cửa sổ nhân viên giới hạn quyền. Truy cập mục được phép rồi thử mở một mục không được phép, ví dụ quản lý sản phẩm hoặc người dùng.

   > RBAC giới hạn nhân viên theo permission. Việc ẩn menu chỉ là hỗ trợ giao diện; backend vẫn kiểm tra quyền ở API nên gõ trực tiếp URL cũng không tạo thêm quyền. Tài khoản staff đồng thời bị chặn khỏi hành vi mua hàng vì chỉ customer mới được đặt hàng.

5. Liên hệ lại phần Chatbot thay vì mở lại chatbot:

   > Ở phần AI vừa demo, backend RAG chỉ cho mô hình sử dụng ngữ cảnh đã truy xuất từ sản phẩm và review được phép công khai. Redis lưu các bộ đếm giới hạn lời gọi và cache dữ liệu ngắn hạn; dữ liệu nghiệp vụ lâu dài vẫn nằm trong PostgreSQL.

**Kết thúc demo:**

> Qua luồng vừa rồi, nhóm đã minh họa một dữ liệu sản phẩm được dùng thống nhất từ quản trị, storefront, AI, Room Planner đến checkout và vận hành đơn hàng. Nestify không chỉ bán một món nội thất, mà cung cấp thêm ngữ cảnh để khách hàng thấy trước, kiểm tra và đưa ra quyết định có cơ sở hơn. Phần demo của nhóm em xin kết thúc; nhóm em sẵn sàng trả lời câu hỏi của hội đồng.

---

## Phương án dự phòng khi demo gặp lỗi

| Sự cố | Cách xử lý ngay | Câu nói thống nhất |
|---|---|---|
| Mạng chậm hoặc API timeout | Chờ tối đa 5 giây, retry một lần, sau đó chuyển sang tab đã mở sẵn hoặc ảnh/video dự phòng | “Môi trường trực tuyến đang phản hồi chậm; nhóm xin dùng trạng thái đã chuẩn bị để tiếp tục đúng luồng nghiệp vụ.” |
| AI trả lời chậm | Chờ tối đa 10 giây; mở ảnh chụp câu trả lời có nguồn | “AI provider đang phản hồi chậm; đây là kết quả của cùng câu hỏi đã được nhóm chạy trước, gồm phần trả lời và nguồn truy xuất.” |
| AI báo không đủ ngữ cảnh | Không hỏi ngẫu nhiên liên tục; dùng chính kết quả đó để giải thích fallback rồi mở ảnh dự phòng | “Đây là cơ chế an toàn: khi không đủ ngữ cảnh, hệ thống không gọi hoặc không cố tạo câu trả lời thiếu căn cứ.” |
| Room Planner không tải WebGL/model | Reload đúng một lần; sau đó mở video 30–45 giây đã quay sẵn | “Thiết bị hoặc tài nguyên 3D hiện chưa tải thành công; nhóm xin dùng bản ghi trên cùng phiên bản để minh họa thao tác.” |
| PayOS không truy cập được | Không tạo lại nhiều Order; chuyển sang COD hoặc mở đơn PayOS đã chuẩn bị | “Order đã tồn tại nên nhóm không tạo lại. Hệ thống cho retry payment session; nhóm xin dùng payment record đã chuẩn bị để minh họa bước xác nhận.” |
| Voucher hết hạn/hết lượt | Bỏ voucher và tiếp tục checkout; không dừng demo để sửa admin | “Voucher được backend kiểm tra lại theo trạng thái hiện tại; mã này không còn đủ điều kiện nên hệ thống không áp dụng.” |
| Sản phẩm hết hàng | Chuyển sang variant dự phòng đã chuẩn bị | “Tồn kho được kiểm tra theo variant; variant này vừa hết hàng nên giao diện không cho tiếp tục mua.” |
| Không tìm thấy đơn vừa tạo ở admin | Dùng mã đơn vừa hiển thị, reload một lần; sau đó mở đơn dự phòng | “Nhóm chuyển sang đơn đã chuẩn bị có cùng cấu trúc để không làm gián đoạn phần trình bày.” |

## Những việc không làm trong demo chính

- Không tạo mới tài khoản, sản phẩm, variant hoặc model 3D từ đầu.
- Không chỉnh tồn kho trực tiếp để giả lập bán hàng.
- Không cố double-click nút đặt hàng để “chứng minh” idempotency; cơ chế này nên giải thích hoặc chứng minh bằng test khi hội đồng hỏi.
- Không hỏi AI câu ngẫu nhiên chưa chạy thử.
- Không thanh toán PayOS bằng tiền thật nếu chưa được nhóm và môi trường demo cho phép.
- Không mở source code hoặc database giữa luồng người dùng, trừ khi hội đồng yêu cầu phản biện kỹ thuật.
- Không khẳng định cảnh báo Room Planner là kiểm tra hình học tuyệt đối.
- Không nói Redis đang xử lý queue chính: cấu hình hiện tại dùng database queue; Redis chủ yếu phục vụ cache, session và bộ đếm.

---

## Các câu phải dùng nhất quán khi trình bày

- Nói: **“120 test case đại diện được tài liệu hóa trong báo cáo.”** Không nói: “120 automated tests”.
- Nói: **“Cảnh báo chồng lấn hỗ trợ quyết định nhưng không chặn thao tác.”**
- Nói: **“Variant là đơn vị bán thực tế.”**
- Nói: **“Cart chưa giữ chỗ tồn kho; tồn kho được kiểm tra và reserve khi tạo Order.”**
- Nói: **“Webhook là luồng xác nhận chính; reconcile là phương án dự phòng.”**
- Nói: **“Không đủ ngữ cảnh thì chatbot không gọi mô hình ngôn ngữ.”**
- Nói: **“Cá nhân hóa chỉ hỗ trợ khám phá, không thay đổi điều kiện giao dịch.”**
- Không khẳng định hệ thống đã có high availability, tự động hoàn tiền PayOS hoặc chịu được tải lớn khi chưa có benchmark.

## Cách phối hợp khi nhiều thành viên cùng nói

- Người kết thúc một phần phải nói luôn câu chuyển ý trước khi giao micro.
- Người tiếp theo bắt đầu trực tiếp bằng nội dung slide, không chào lại hội đồng.
- Nếu đổi người tại slide chuyển chương, chỉ cần nói: **“Tiếp theo, bạn ... sẽ trình bày về ...”**
- Không giải thích chi tiết code trên slide chính. Khi hội đồng hỏi sâu, mở sơ đồ hoặc slide phụ lục tương ứng.
