# Kịch bản thuyết trình đồ án Nestify

**Thời lượng mục tiêu:** khoảng 25 phút.  
**Phạm vi:** 29 slide theo `../../slides.md`.  
**Nguyên tắc:** nói để Hội đồng hiểu hệ thống; không đọc nguyên văn nội dung trên slide.

## Cách sử dụng kịch bản

- Phần in nghiêng trong ngoặc là chỉ dẫn cho người nói, không đọc thành lời.
- Câu “Chuyển ý” giúp bàn giao giữa thành viên hoặc sang slide kế tiếp.
- Khi thiếu thời gian, bỏ đoạn có nhãn **Có thể rút gọn**, nhưng vẫn giữ câu chốt của slide.
- Tên tiếng Anh trong code chỉ dùng khi cần giải thích; ưu tiên nói bằng tiếng Việt.

---

## Slide 1 — Nestify

**Người nói: Võ Thành Công**

Kính chào Thầy và Quý Hội đồng. Nhóm chúng em xin trình bày đồ án tốt nghiệp với đề tài “Phát triển website kinh doanh sản phẩm nội thất Nestify”.

Nestify là một hệ thống thương mại điện tử nội thất, nhưng trọng tâm của nhóm không chỉ là đưa sản phẩm lên website. Vấn đề chúng em muốn giải quyết là sự thiếu chắc chắn của khách hàng trước khi mua: món đồ có vừa phòng không, có hợp với không gian không, và lựa chọn này có thực sự phù hợp hay không.

Đồ án được thực hiện bởi sáu thành viên dưới sự hướng dẫn của Thầy Trần Bá Hộ.

**Chuyển ý:** Trước tiên, nhóm xin giới thiệu ngắn gọn nội dung của phần trình bày.

---

## Slide 2 — Nội dung trình bày

Bài trình bày gồm bốn phần.

Thứ nhất là bài toán và giải pháp mà Nestify hướng tới. Thứ hai là cách các thành phần trong hệ thống phối hợp với nhau. Thứ ba là sản phẩm thực tế nhóm đã xây dựng, bao gồm cả trải nghiệm mua hàng và khu vực quản trị. Cuối cùng là kết quả kiểm thử, những giới hạn còn tồn tại và hướng phát triển.

Nhóm sẽ tập trung vào cách hệ thống hoạt động và lý do của các quyết định thiết kế, thay vì chỉ lần lượt giới thiệu từng màn hình.

---

## Slide 3 — Bài toán và giải pháp

Ở phần đầu tiên, nhóm xin bắt đầu từ khó khăn thực tế của việc mua nội thất trực tuyến.

---

## Slide 4 — Khách hàng cần trả lời ba câu hỏi trước khi mua

Khi mua một món đồ nội thất, khách hàng thường phải trả lời ba câu hỏi.

Câu hỏi đầu tiên là món đồ có vừa với căn phòng hay không. Ảnh sản phẩm có thể đẹp, nhưng nếu kích thước không phù hợp thì khách vẫn không thể sử dụng.

Câu hỏi thứ hai là món đồ có hợp với màu sắc và phong cách chung của căn phòng không.

Câu hỏi cuối cùng là khách đã có đủ cơ sở để quyết định chưa, hay vẫn đang lựa chọn chủ yếu theo cảm giác.

Nếu chọn sai, khách có thể phải chịu thêm chi phí vận chuyển, đổi trả và sắp xếp lại không gian. Vì vậy, vấn đề của Nestify không chỉ là giúp khách tìm được sản phẩm, mà là giúp họ giảm rủi ro trước khi mua.

---

## Slide 5 — Nestify giải quyết ba lớp nhu cầu

Từ bài toán đó, nhóm chia phạm vi hệ thống thành ba lớp.

Lớp thứ nhất là các chức năng mua sắm cơ bản: xem sản phẩm, chọn biến thể, dùng giỏ hàng, voucher, tạo đơn và đánh giá.

Lớp thứ hai là hỗ trợ quyết định. Chatbot giúp khách tra cứu thông tin từ dữ liệu đã xác nhận, còn Room Planner giúp thử sản phẩm trong một căn phòng có kích thước cụ thể.

Lớp thứ ba là vận hành cửa hàng. Quản trị viên cần chuẩn bị sản phẩm, theo dõi tồn kho theo biến thể, xử lý đơn, thanh toán và xem báo cáo.

Điểm quan trọng là ba lớp này không tách rời. Dữ liệu quản trị chuẩn bị sẽ đi tới storefront, được khách lựa chọn, sau đó trở thành dữ liệu giao dịch và quay lại khu vực vận hành.

**Chuyển ý:** Tiếp theo, bạn Huỳnh Văn Tài sẽ trình bày cách hành trình này vận hành trong hệ thống.

---

## Slide 6 — Cách hệ thống hoạt động

**Người nói: Huỳnh Văn Tài**

Ở phần này, em xin trình bày hệ thống từ hai phía: hành trình của khách hàng và công việc chuẩn bị của quản trị viên.

---

## Slide 7 — Từ chưa chắc chắn đến một quyết định có cơ sở

Hành trình của khách bắt đầu từ danh sách sản phẩm. Khách có thể tìm kiếm, lọc và mở trang chi tiết để xem đúng biến thể mình quan tâm.

Nếu cần thêm cơ sở, khách có thể hỏi trợ lý AI hoặc đưa sản phẩm vào Room Planner để thử bố trí. Đây là hai công cụ hỗ trợ, không phải hai bước bắt buộc.

Sau khi đã lựa chọn, khách thêm đúng biến thể vào giỏ, kiểm tra chi phí, chọn địa chỉ và phương thức thanh toán. Sau khi đặt, khách tiếp tục theo dõi lịch sử đơn và chỉ có thể đánh giá khi đáp ứng điều kiện sau mua.

Như vậy, hành trình không dừng ở nút đặt hàng mà kéo dài từ khám phá đến hoạt động sau mua.

---

## Slide 8 — Trước khi khách mua, dữ liệu phải được chuẩn bị

Để hành trình vừa trình bày hoạt động chính xác, quản trị viên phải chuẩn bị dữ liệu trước.

Đầu tiên là danh mục và sản phẩm. Sau đó, mỗi sản phẩm được khai báo các biến thể với SKU, giá và số lượng riêng. Hình ảnh và model 3D cũng phải được gắn đúng sản phẩm hoặc biến thể.

Chỉ những lựa chọn đang được phép bán mới xuất hiện cho khách. Sau khi có giao dịch, quản trị viên tiếp tục xử lý đơn hàng, voucher, đánh giá và người dùng trong khu vực quản trị.

Ở đây, dữ liệu sản phẩm là điểm nối giữa hai phía: quản trị viên chuẩn bị một lần, còn storefront, giỏ hàng, Room Planner và đơn hàng cùng sử dụng dữ liệu đó.

**Chuyển ý:** Để làm rõ hệ thống lưu và tổ chức dữ liệu này như thế nào, em xin chuyển phần trình bày cho bạn Trần Đặng Chính Phước.

---

## Slide 9 — ERD ghi nhớ ba nhóm dữ liệu

**Người nói: Trần Đặng Chính Phước**

ERD trong báo cáo được rút gọn còn 13 thực thể logic để phục vụ việc trình bày và phản biện. Nhóm chia chúng thành ba cụm.

Cụm thứ nhất là dữ liệu người dùng, gồm tài khoản và địa chỉ.

Cụm thứ hai mô tả những lựa chọn khách có thể cân nhắc: danh mục, sản phẩm, biến thể và nội dung đa phương tiện.

Cụm thứ ba ghi lại cam kết mua bán: giỏ hàng, yêu thích, voucher, đơn hàng, chi tiết đơn, lịch sử thanh toán và đánh giá.

Điểm cần nhấn mạnh là product và variant không giống nhau. Product mô tả một dòng sản phẩm; variant mới là đơn vị thực tế được bán, có SKU, giá và tồn kho riêng.

ERD này là mô hình logic dùng trong báo cáo, không cố gắng sao chép toàn bộ các bảng kỹ thuật của database runtime.

---

## Slide 10 — Hệ thống có hai khu vực giao diện

Về giao diện, hệ thống được chia thành hai khu vực chính.

Khu vực khách hàng gồm các trang khám phá sản phẩm, chi tiết sản phẩm, Room Planner, yêu thích, giỏ hàng, thanh toán, lịch sử đơn và tài khoản.

Khu vực quản trị gồm dashboard, danh mục, sản phẩm, model 3D, đơn hàng, voucher, đánh giá và người dùng.

Việc chia hai khu vực giúp giao diện phù hợp với mục tiêu của từng đối tượng. Tuy nhiên, quyền thực thi cuối cùng vẫn được kiểm tra ở backend; việc một nút không xuất hiện trên giao diện không được xem là cơ chế bảo mật.

---

## Slide 11 — Kiến trúc tách giao diện, API và dữ liệu

Về kiến trúc triển khai, trình duyệt tải ứng dụng React từ Vercel. Từ trình duyệt, các yêu cầu nghiệp vụ được gửi đến Laravel API qua Nginx và HTTPS.

Backend sử dụng PostgreSQL cho dữ liệu chính và Redis cho các nhu cầu hỗ trợ. Worker xử lý thư, sự kiện outbox và một số tác vụ nền.

Các dịch vụ ngoài được sử dụng theo phạm vi cụ thể: Cloudinary lưu hình ảnh và model, PayOS xử lý thanh toán trực tuyến, còn dịch vụ AI hỗ trợ quy trình RAG.

Dữ liệu PostgreSQL được sao lưu sang Google Cloud Storage. Kiến trúc hiện tại phù hợp với phạm vi đồ án, nhưng nhóm không tuyên bố đây là kiến trúc nhiều vùng hoặc có khả năng chịu tải lớn khi chưa có số liệu đo.

**Chuyển ý:** Sau phần dữ liệu và kiến trúc, bạn Lê Thành Vinh sẽ trình bày những trải nghiệm nổi bật đã được xây dựng.

---

## Slide 12 — Sản phẩm đã xây dựng

**Người nói: Lê Thành Vinh**

Ở phần này, em xin trình bày sản phẩm thực tế theo hành trình sử dụng, bắt đầu từ storefront và hai chức năng hỗ trợ quyết định.

---

## Slide 13 — Storefront nối khám phá với quyết định mua

Storefront được tổ chức theo ba chặng: khám phá, thử trong không gian và đưa ra quyết định.

Ở chặng khám phá, khách tìm và lọc sản phẩm từ catalog. Khi cần kiểm tra khả năng bố trí, khách có thể đưa đúng biến thể vào Room Planner. Sau đó, giỏ hàng và checkout giúp khách xác nhận lại lựa chọn cùng chi phí.

Ba màn hình trên slide không phải ba phần độc lập. Chúng cùng sử dụng dữ liệu biến thể để bảo đảm món đồ khách xem, món đồ xuất hiện trong phòng và món đồ được mua là cùng một lựa chọn.

---

## Slide 14 — Một sản phẩm được chuẩn bị một lần và dùng xuyên hệ thống

Ở khu vực quản trị, sản phẩm được tạo cùng thông tin mô tả, các biến thể và nội dung đa phương tiện.

Mỗi biến thể có SKU, giá, tồn kho và trạng thái bán riêng. Model 3D cũng được gắn với biến thể phù hợp để Room Planner sử dụng đúng món đồ.

Khi dữ liệu được lưu hợp lệ và sản phẩm được bật bán, storefront sử dụng chính dữ liệu đó để hiển thị lựa chọn cho khách. Vì vậy, quản trị và storefront không duy trì hai bản dữ liệu riêng.

Một thay đổi có kiểm soát ở quản trị sẽ phản ánh vào đúng lựa chọn mà khách nhìn thấy.

---

## Slide 15 — Khách mua một biến thể, không mua tên sản phẩm chung

Đây là điểm quan trọng trong cách Nestify mô hình hóa sản phẩm.

Product giúp khách nhận biết một món đồ, ví dụ một mẫu sofa. Nhưng biến thể mới xác định chính xác màu hoặc chất liệu, SKU, giá và số lượng có thể bán.

Vì vậy, lựa chọn trên trang chi tiết, dòng trong giỏ hàng, sản phẩm trong Room Planner và dòng trong đơn hàng đều phải tham chiếu cùng một biến thể.

Nếu biến thể hết hàng, bị ẩn hoặc đã dừng bán, hệ thống sẽ chặn thao tác phù hợp và tiếp tục kiểm tra lại ở checkout. Điều này tránh trường hợp khách nhìn một lựa chọn nhưng thực tế lại mua một SKU khác.

---

## Slide 16 — Chatbot chỉ trả lời khi có ngữ cảnh phù hợp

Khi khách đặt câu hỏi, hệ thống không gửi thẳng toàn bộ câu hỏi cho AI để trả lời tự do.

Đầu tiên, hệ thống truy xuất ngữ cảnh liên quan từ dữ liệu sản phẩm và đánh giá đã duyệt. Sau đó, hệ thống kiểm tra mức phù hợp. Nếu ngữ cảnh đủ căn cứ, AI tổng hợp câu trả lời và trả kèm nguồn để khách có thể kiểm tra lại.

Nếu câu hỏi nằm ngoài phạm vi, chatbot từ chối và chuyển hướng. Nếu không có đủ ngữ cảnh, hệ thống không gọi mô hình ngôn ngữ.

Cách làm này giúp chatbot đóng vai trò trợ lý mua sắm dựa trên dữ liệu Nestify, thay vì trả lời như một chatbot kiến thức tổng quát.

---

## Slide 17 — Room Planner giúp khách thử trước khi mua

Room Planner cho phép khách tạo căn phòng theo kích thước thực tế, sau đó thêm đúng biến thể nội thất từ catalog.

Khách có thể di chuyển và xoay vật thể để thử nhiều phương án bố trí. Sau khi hoàn thành, khách có thể lưu, chia sẻ phương án hoặc thêm sản phẩm trực tiếp vào giỏ.

Hệ thống có cảnh báo khi vật thể chồng lấn hoặc gây rủi ro bố trí. Cảnh báo này giúp khách nhận biết vấn đề nhưng không khóa cứng thao tác, vì trong một số trường hợp khách vẫn cần tạm đặt vật thể để tiếp tục chỉnh sửa.

Giới hạn hiện tại là phần kiểm tra hình học vẫn phụ thuộc nhiều vào phía client và chưa hỗ trợ mặt bằng polygon tự do.

**Chuyển ý:** Tiếp theo, bạn Lê Quang Gia Bảo sẽ trình bày sâu hơn về quá trình mua hàng và cách quản trị viên vận hành bán hàng.

---

## Slide 18 — Giỏ hàng cho khách xem lại trước khi cam kết

**Người nói: Lê Quang Gia Bảo**

Sau khi khách chọn sản phẩm, giỏ hàng là nơi kiểm tra lại trước khi tạo đơn.

Khách có thể xác nhận đúng biến thể, số lượng và đơn giá; thay đổi số lượng hoặc xóa dòng hàng. Khách cũng có thể chọn mã giảm giá và xem trước tổng số tiền còn phải trả.

Sang checkout, khách chọn địa chỉ giao hàng và phương thức COD hoặc PayOS.

Tuy nhiên, các con số ở giỏ hàng vẫn chỉ là kết quả xem trước. Backend sẽ kiểm tra lại toàn bộ dữ liệu ở thời điểm khách bấm đặt hàng.

---

## Slide 19 — Khi khách đặt hàng, hệ thống kiểm tra lại lần cuối

Khi khách bấm đặt hàng, backend thực hiện một lần kiểm tra cuối.

Hệ thống xác nhận người thao tác là khách hàng hợp lệ, sau đó kiểm tra lại biến thể, giá hiện hành, tồn khả dụng, quyền sử dụng địa chỉ và điều kiện voucher.

Nếu mọi dữ liệu hợp lệ, hệ thống tạo đơn, lưu bản chụp giá và địa chỉ, giữ tồn kho và ghi nhận lượt sử dụng voucher trong cùng một transaction.

Nếu một bước thất bại, toàn bộ thay đổi được hoàn tác. Hệ thống không để lại một đơn hàng dở dang hoặc một phần tồn kho bị giữ sai.

Đây cũng là điểm giúp hệ thống chống giá cũ, voucher hết lượt và hai khách cùng mua vượt lượng tồn cuối.

---

## Slide 20 — COD và PayOS dùng chung đơn hàng, khác cách xác nhận tiền

COD và PayOS đều bắt đầu bằng việc tạo đơn và giữ tồn kho. Điểm khác nhau nằm ở cách xác nhận tiền.

Với COD, đơn chờ quản trị viên xác nhận và tiền được thu theo quy trình giao hàng.

Với PayOS, đơn chuyển sang trạng thái chờ thanh toán trực tuyến. Kết quả được xác nhận bằng webhook; nếu webhook đến chậm, hệ thống có cơ chế đối soát khi khách quay lại website.

Hai nhánh webhook và đối soát dùng chung cơ chế ghi nhận lũy đẳng, nên cùng một giao dịch không được ghi hai lần và tồn kho không bị trừ hai lần.

Như vậy, hai phương thức dùng chung dữ liệu đơn hàng và tồn kho, chỉ khác nhau ở cách xác nhận thanh toán.

---

## Slide 21 — Sau khi đặt hàng, khách vẫn còn một hành trình

Sau khi đơn được tạo, khách có thể xem và lọc lịch sử theo trạng thái, sau đó mở chi tiết để theo dõi thanh toán và giao hàng.

Khách chỉ được hủy khi trạng thái đơn còn cho phép. Khi đơn đã đi vào giai đoạn vận chuyển không thể đảo ngược tùy ý, backend sẽ từ chối yêu cầu hủy.

Khi đơn hoàn thành, khách có thể đánh giá sản phẩm đã mua. Hệ thống kiểm tra quyền sở hữu, trạng thái đơn và quy tắc đánh giá trước khi lưu.

Ngoài ra, một khách hàng không thể xem hoặc thao tác trên đơn của người khác. Như vậy, lịch sử đơn vừa là nơi theo dõi vừa là điểm kiểm soát các hành động sau mua.

---

## Slide 22 — Dashboard chỉ ra việc cần làm; trang đơn hàng là nơi xử lý

Ở phía quản trị, dashboard tổng hợp doanh thu theo kỳ, trạng thái đơn, sản phẩm nổi bật và các mặt hàng sắp hết.

Dashboard không tự thay đổi dữ liệu đơn hàng. Vai trò của nó là chỉ ra việc cần làm và đưa quản trị viên đến đúng hàng đợi, ví dụ đơn đang xử lý, đang giao, giao thất bại hoặc cần đối soát và hoàn tiền.

Tại trang đơn hàng, quản trị viên chỉ được chuyển trạng thái theo những bước hợp lệ. Nếu giao hàng thất bại, hệ thống chưa hoàn kho ngay; chỉ khi hàng thực sự quay về cửa hàng thì số lượng mới được cộng lại.

Với đơn PayOS cần hoàn tiền, hệ thống ghi nhận nghĩa vụ và nhắc việc, nhưng bước chuyển tiền thực tế hiện vẫn được thực hiện thủ công và có lưu vết.

Điểm nhóm muốn nhấn mạnh là khu vực quản trị không chỉ thực hiện CRUD sản phẩm. Nó hỗ trợ một ca bán hàng từ lúc có đơn mới đến khi giao thành công, xử lý thất bại hoặc hoàn tiền.

**Chuyển ý:** Sau phần sản phẩm và vận hành bán hàng, em xin chuyển cho bạn Lê Kiến Tấn trình bày kết quả kiểm thử cùng những giới hạn của hệ thống.

---

## Slide 23 — Kiểm thử, giới hạn và kết luận

**Người nói: Lê Kiến Tấn**

Ở phần cuối, em xin trình bày cách nhóm kiểm tra hệ thống, cách sản phẩm được triển khai và những giới hạn nhóm đã xác định.

---

## Slide 24 — Kiểm thử bao phủ từ mua sắm đến vận hành

Nhóm tổng hợp 120 test case đại diện trong báo cáo. Con số này là số ca trong ma trận trình bày, không phải tổng số automated test trong mã nguồn.

Nhóm mua sắm bao gồm tài khoản, sản phẩm, danh sách yêu thích, giỏ hàng, voucher và thanh toán.

Nhóm giao dịch kiểm tra việc tạo đơn, giữ tồn kho, ghi nhận thanh toán và các yêu cầu xảy ra đồng thời, ví dụ hai khách cùng mua lượng tồn cuối.

Các chức năng nổi bật gồm phòng 3D, chatbot trả lời có nguồn và cá nhân hóa. Phần quản trị và vận hành bao gồm báo cáo, đơn hàng, đánh giá, quyền truy cập và môi trường triển khai.

Ngoài việc kiểm tra trường hợp thành công, nhóm chú trọng những tình huống dễ làm sai dữ liệu như yêu cầu lặp, webhook đến chậm, chuyển trạng thái không hợp lệ và rollback khi một bước tạo đơn thất bại.

---

## Slide 25 — Từ mã nguồn đến môi trường vận hành

Quy trình triển khai đi qua ba bước chính: kiểm thử, đóng gói và triển khai đúng phiên bản mã nguồn.

Phần giao diện được phân phối qua Vercel. Phần API chạy trên máy chủ Google Cloud, phía trước là Nginx và HTTPS. Dữ liệu chính nằm trong PostgreSQL, còn bản sao lưu được chuyển sang Google Cloud Storage.

Website hiện được truy cập qua tên miền nestify.asia.

Việc triển khai theo commit SHA giúp nhóm xác định phiên bản mã nguồn tương ứng với bản đang chạy. Tuy nhiên, kiến trúc hiện vẫn dựa trên một VM và một PostgreSQL nên chưa loại bỏ điểm lỗi đơn.

---

## Slide 26 — Giới hạn hiện tại được xác định rõ

Nhóm xác định bốn nhóm giới hạn chính.

Thứ nhất, phòng 3D chưa hỗ trợ mặt bằng tự do và phần kiểm tra hình học còn phụ thuộc nhiều vào trình duyệt.

Thứ hai, hiệu năng 3D thay đổi theo thiết bị và khả năng WebGL.

Thứ ba, chất lượng chatbot phụ thuộc dữ liệu đã được lập chỉ mục và độ ổn định của nhà cung cấp AI.

Thứ tư, hoàn tiền PayOS vẫn có bước thủ công; hạ tầng một VM và một PostgreSQL vẫn là điểm lỗi đơn.

Ngoài ra, bản sao lưu đã được kiểm tra tính toàn vẹn nhưng nhóm chưa diễn tập khôi phục định kỳ, và chưa có số liệu kiểm thử tải để đưa ra kết luận về khả năng chịu tải lớn.

---

## Slide 27 — Hướng phát triển đi từ giới hạn đã xác nhận

Hướng phát triển được xây dựng trực tiếp từ các giới hạn vừa nêu.

Với phòng 3D, nhóm có thể đưa các kiểm tra hình học quan trọng về máy chủ và hỗ trợ mặt bằng tự do.

Với 3D, nhóm tiếp tục chuẩn hóa mô hình và kiểm thử trên nhiều loại thiết bị.

Với chatbot, cần xây dựng bộ câu hỏi để đo chất lượng truy xuất và trả lời thay vì chỉ đánh giá cảm tính.

Với vận hành, nhóm hướng tới tự động hóa hoàn tiền, phục hồi tác vụ bị gián đoạn và diễn tập khôi phục dữ liệu định kỳ.

Việc mở rộng thành nhiều máy chủ hoặc dùng cơ sở dữ liệu được quản lý chỉ nên thực hiện sau khi có dữ liệu tải thực tế, thay vì mở rộng theo giả định.

---

## Slide 28 — Sáu thành viên cùng xây dựng một sản phẩm

Đồ án được chia theo các miền trách nhiệm, nhưng không phải sáu phần tách rời.

Các thành viên phụ trách từ giao diện mua sắm, tài khoản, danh mục, quản trị, chatbot, phòng 3D đến đơn hàng, thanh toán, tồn kho và đánh giá.

Điểm kết nối chung là dữ liệu biến thể và vòng đời đơn hàng. Một sản phẩm do quản trị viên chuẩn bị phải đi đúng qua khu vực mua sắm, phòng 3D, giỏ hàng, thanh toán và hoạt động sau mua.

Việc chia trách nhiệm giúp từng thành viên có phạm vi rõ ràng, còn kiểm thử tích hợp giúp bảo đảm các phần hoạt động cùng nhau như một sản phẩm.

---

## Slide 29 — Nestify nối sự rõ ràng của khách với khả năng vận hành của cửa hàng

Qua đồ án này, nhóm đã xây dựng một hành trình trong đó khách có thể hiểu sản phẩm, thử trong không gian và chọn đúng biến thể trước khi mua.

Ở phía sau, hệ thống bảo vệ giá, tồn kho, đơn hàng và thanh toán bằng các quy tắc nghiệp vụ cùng cơ chế kiểm tra ở máy chủ.

Quản trị viên có thể chuẩn bị dữ liệu bán hàng, nhìn thấy công việc cần xử lý và theo dõi đơn hàng đến kết quả cuối.

Thông điệp nhóm muốn kết lại là: **Thấy trước để quyết định; kiểm soát được để vận hành.**

Nhóm Nestify xin chân thành cảm ơn Thầy và Quý Hội đồng đã lắng nghe. Nhóm sẵn sàng trình bày phần demo và trả lời các câu hỏi của Hội đồng.

---

# Kịch bản rút gọn khi sắp hết thời gian

Nếu thời gian còn dưới 5 phút khi bắt đầu Slide 23:

- Slide 23: chỉ nói một câu chuyển chương.
- Slide 24: nói bốn nhóm kiểm thử và làm rõ “120 test case đại diện”.
- Slide 25: nói một câu về Vercel, một câu về VM/PostgreSQL và backup.
- Slide 26–27: mỗi slide chỉ nói bốn ý đang hiển thị, không mở rộng.
- Slide 28: chỉ nói “chia theo trách nhiệm nhưng nối qua biến thể và vòng đời đơn”.
- Slide 29: giữ nguyên ba đoạn kết và lời cảm ơn.

# Các câu hỏi chuyển người nói

- Slide 5 → 6: “Tiếp theo, bạn Huỳnh Văn Tài sẽ trình bày cách hành trình này vận hành trong hệ thống.”
- Slide 8 → 9: “Để làm rõ hệ thống tổ chức dữ liệu như thế nào, em xin chuyển cho bạn Trần Đặng Chính Phước.”
- Slide 11 → 12: “Sau phần dữ liệu và kiến trúc, bạn Lê Thành Vinh sẽ trình bày các trải nghiệm nổi bật.”
- Slide 17 → 18: “Tiếp theo, bạn Lê Quang Gia Bảo sẽ trình bày quá trình mua hàng và quản trị bán hàng.”
- Slide 22 → 23: “Cuối cùng, bạn Lê Kiến Tấn sẽ trình bày kiểm thử, giới hạn và kết luận.”

# Những cách diễn đạt cần tránh

- Không nói “AI luôn trả lời chính xác”; nói “AI trả lời dựa trên ngữ cảnh được truy xuất và kèm nguồn”.
- Không nói “Room Planner bảo đảm đồ chắc chắn vừa”; nói “Room Planner hỗ trợ nhận biết tỷ lệ và rủi ro bố trí”.
- Không nói “hệ thống không bao giờ oversell”; nói “hệ thống có lớp bảo vệ nguyên tử và kiểm thử cạnh tranh để ngăn bán vượt tồn trong phạm vi đã kiểm tra”.
- Không nói “hoàn tiền PayOS tự động”; nói “hệ thống ghi nhận và nhắc nghĩa vụ hoàn, còn bước chuyển tiền hiện thực hiện thủ công”.
- Không nói “đã chịu được lượng truy cập lớn” khi chưa có benchmark tải.
- Không gọi `stock_quantity` là tồn khả dụng; tồn khả dụng phải trừ lượng đang được giữ.
