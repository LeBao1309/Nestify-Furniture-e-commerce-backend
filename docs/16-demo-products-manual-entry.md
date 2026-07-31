# Bộ dữ liệu 40 sản phẩm demo — nhập tay qua Admin Panel

Tài liệu này phản ánh đúng luồng tạo dữ liệu hiện tại:

1. Tạo product bằng 8 field trên form.
2. Sau khi lưu, thêm variant và hình ảnh ở trang chỉnh sửa.

Project chưa hỗ trợ discount/sale price ở cấp product hoặc variant, vì vậy bộ dữ liệu không chứa giá khuyến mãi. Ký hiệu `∅` nghĩa là để trống, không nhập ký tự này vào form.

## Kịch bản demo SEO thật

Các field SEO để `∅` trong bảng A là trạng thái đầu vào có chủ ý, dùng chứng minh trọn luồng thay vì giả lập dữ
liệu đã tối ưu: tạo product → chạy Gemini tạo draft → admin review/apply → metadata được publish trên URL
canonical → product active xuất hiện trong sitemap → HTML prerender chứa title/description/Product JSON-LD.

Khi phản biện, chọn tối thiểu các case: một product nhiều variant để chứng minh `AggregateOffer` và low/high
price; một product toàn bộ variant hết hàng để chứng minh `OutOfStock`; một product archived để chứng minh bị
loại khỏi sitemap; một product còn thiếu SEO để so sánh fallback với metadata đã duyệt. Không nhập rating,
review, giá hoặc tồn kho giả chỉ để làm structured data đẹp.

## Bảng A — Product

| name | slug | category | status | description | meta_title | focus_keyword | meta_description |
|---|---|---|---|---|---|---|---|
| Sofa Vòm Mây | sofa-vom-may | Ghế sofa | active | Sofa bọc vải dệt màu trung tính, khung gỗ cao su và đệm mút đàn hồi vừa. Kích thước khoảng 210 × 88 × 78 cm, phù hợp làm chỗ ngồi chính cho phòng khách gia đình. | ∅ | ∅ | ∅ |
| Trường Kỷ An Nhiên | truong-ky-an-nhien | Ghế sofa | active | Trường kỷ hai chỗ dùng khung gỗ tần bì, bề mặt phủ dầu và đệm vải tháo rời. Sản phẩm rộng khoảng 160 cm, thích hợp cho căn hộ nhỏ hoặc góc đọc sách. | ∅ | ∅ | ∅ |
| Ghế Dài Lam Sơn | ghe-dai-lam-son | Ghế sofa | active | Ghế dài có khung kim loại sơn tĩnh điện, bọc vải dày và tay vịn bo mềm. Kích thước 185 × 82 × 76 cm giúp bố trí gọn trong phòng khách có diện tích vừa. | ∅ | ∅ | ∅ |
| Đi-văng Hạ Vy | di-vang-ha-vy | Ghế sofa | active | Đi-văng bọc vải nhung mờ, chân gỗ đặc và lớp đệm có độ lún êm. Chiều dài khoảng 225 cm, cung cấp không gian nằm thư giãn hoặc tiếp ba người. | ∅ | ∅ | ∅ |
| Bàn Thấp Sỏi Tròn | ban-thap-soi-tron | Bàn trà | active | Bàn trà làm từ gỗ cao su ghép, mặt bàn bo tròn và phủ lớp chống ẩm. Kích thước khoảng 80 × 55 × 38 cm, thuận tiện đặt đồ uống và sách ở phòng khách nhỏ. | ∅ | ∅ | ∅ |
| Kỷ Trà Song Diệp | ky-tra-song-diep | Bàn trà | active | Bộ kỷ trà gồm hai mặt bàn MDF chống ẩm phủ veneer sồi và chân thép sơn mờ. Hai bàn có đường kính 60 cm và 45 cm, có thể lồng gọn hoặc tách ra sử dụng. | ∅ | ∅ | ∅ |
| Mặt Bàn Nguyệt Quế | mat-ban-nguyet-que | Bàn trà | active | Bàn có mặt kính cường lực màu khói kết hợp khung gỗ uốn cong chắc chắn. Kích thước khoảng 105 × 60 × 40 cm tạo diện tích bày đồ rộng mà vẫn giữ cảm giác thoáng. | ∅ | ∅ | ∅ |
| Đôn Trà Hộp Mộc | don-tra-hop-moc | Bàn trà | active | Đôn trà dạng hộp được làm từ gỗ keo, có ngăn mở để cất tạp chí hoặc điều khiển. Sản phẩm rộng 50 cm, cao 42 cm và có thể dùng như bàn phụ cạnh sofa. | ∅ | ∅ | ∅ |
| Kệ Tivi Đường Chân Trời | ke-tivi-duong-chan-troi | Kệ TV | active | Kệ TV làm từ MDF chống ẩm phủ laminate, gồm hai hộc kín và một khoang thiết bị mở. Kích thước khoảng 180 × 42 × 48 cm phù hợp với TV từ 50 đến 65 inch. | ∅ | ∅ | ∅ |
| Bệ Máy Hình Khối | be-may-hinh-khoi | Kệ TV | active | Bệ máy có kết cấu gỗ công nghiệp phủ melamine và chân thép thấp chịu lực. Chiều dài 140 cm giúp bố trí TV cùng đầu phát trong phòng khách nhỏ. | ∅ | ∅ | ∅ |
| Tủ TV Cánh Mây | tu-tv-canh-may | Kệ TV | active | Tủ TV kết hợp khung gỗ cao su với cánh đan sợi tổng hợp thông thoáng. Kích thước 200 × 45 × 52 cm, cung cấp nhiều chỗ cất thiết bị và phụ kiện giải trí. | ∅ | ∅ | ∅ |
| Kệ Màn Hình Bắc Hà | ke-man-hinh-bac-ha | Kệ TV | active | Kệ màn hình sử dụng gỗ keo ghép phủ dầu, các cạnh được bo nhẹ để hạn chế va chạm. Sản phẩm dài khoảng 160 cm và có rãnh đi dây phía sau để giữ khu vực TV gọn gàng. | ∅ | ∅ | ∅ |
| Tủ Trưng Bày Ô Cửa | tu-trung-bay-o-cua | Tủ kệ | active | Tủ trưng bày làm từ MDF phủ veneer, gồm ba tầng mở và hai ngăn cánh kín. Kích thước khoảng 90 × 38 × 180 cm phù hợp lưu trữ sách, đồ trang trí và vật dụng gia đình. | ∅ | ∅ | ∅ |
| Giá Sách Bậc Thang | gia-sach-bac-thang | Tủ kệ | active | Giá sách có khung thép sơn tĩnh điện kết hợp năm tầng gỗ công nghiệp chống xước. Kích thước 75 × 35 × 170 cm giúp tận dụng chiều cao ở phòng làm việc hoặc phòng khách. | ∅ | ∅ | ∅ |
| Hệ Kệ Nếp Gấp | he-ke-nep-gap | Tủ kệ | active | Hệ kệ gồm các khoang lệch tầng bằng gỗ cao su ghép và chốt liên kết kim loại. Sản phẩm rộng khoảng 120 cm, dùng để phân khu nhẹ hoặc trưng bày nhiều nhóm đồ vật. | ∅ | ∅ | ∅ |
| Rương Cửa Lùa Bình Minh | ruong-cua-lua-binh-minh | Tủ kệ | active | Tủ thấp có hai cánh cửa lùa bằng gỗ công nghiệp phủ laminate và tay nắm âm. Kích thước 150 × 40 × 75 cm phù hợp cất đồ dùng phòng khách hoặc làm tủ phụ phòng ăn. | ∅ | ∅ | ∅ |
| Giường Mộc Tĩnh Lặng | giuong-moc-tinh-lang | Giường ngủ | active | Giường dùng khung gỗ cao su đặc, nan giường chịu lực và đầu giường bọc vải. Sản phẩm có ba lựa chọn lọt lòng 140 × 200, 160 × 200 và 180 × 200 cm để phù hợp nhiều diện tích phòng ngủ. | ∅ | ∅ | ∅ |
| Phản Ngủ Gió Nội | phan-ngu-gio-noi | Giường ngủ | active | Phản ngủ có bệ thấp bằng gỗ keo ghép, bề mặt phủ dầu và các góc bo tròn. Kích thước nệm 140 × 200 cm tạo cảm giác gần sàn, phù hợp phòng ngủ gọn. | ∅ | ∅ | ∅ |
| Khung Giường Dải Ngân | khung-giuong-dai-ngan | Giường ngủ | active | Khung giường làm từ thép sơn tĩnh điện kết hợp đầu giường gỗ công nghiệp vân sáng. Kích thước 180 × 200 cm và khoảng trống gầm 20 cm giúp vệ sinh thuận tiện. | ∅ | ∅ | ∅ |
| Bệ Ngủ Hoàng Hôn | be-ngu-hoang-hon | Giường ngủ | active | Bệ ngủ bọc vải toàn phần trên khung gỗ chắc chắn, kèm lớp đệm mỏng quanh thành. Sản phẩm dành cho nệm 180 × 200 cm, mang lại bề mặt tựa êm và hạn chế góc cứng. | ∅ | ∅ | ∅ |
| Tủ Áo Cánh Phẳng | tu-ao-canh-phang | Tủ quần áo | active | Tủ quần áo làm từ MDF chống ẩm phủ melamine, bên trong có thanh treo và các ngăn gấp. Ba phiên bản hai, ba hoặc bốn cánh đáp ứng nhu cầu lưu trữ từ cá nhân đến gia đình. | ∅ | ∅ | ∅ |
| Hộc Áo Kính Mờ | hoc-ao-kinh-mo | Tủ quần áo | active | Tủ sử dụng khung gỗ công nghiệp kết hợp hai cánh kính mờ và tay nắm nhôm. Kích thước khoảng 120 × 55 × 200 cm giúp quan sát bố cục bên trong mà vẫn che bớt đồ dùng. | ∅ | ∅ | ∅ |
| Buồng Đồ Cửa Trượt | buong-do-cua-truot | Tủ quần áo | active | Buồng đồ có hai cánh trượt phủ laminate, ray nhôm giảm chấn và hệ ngăn chia linh hoạt. Kích thước 180 × 60 × 220 cm phù hợp phòng ngủ cần tiết kiệm khoảng mở cửa. | ∅ | ∅ | ∅ |
| Tủ Đứng Vân Sương | tu-dung-van-suong | Tủ quần áo | active | Tủ đứng bốn cánh dùng gỗ công nghiệp lõi xanh, gồm hai khoang treo và cụm ngăn kéo bên trong. Kích thước 200 × 60 × 220 cm cung cấp dung lượng lớn cho quần áo và chăn mỏng. | ∅ | ∅ | ∅ |
| Tab Đầu Giường Hạt Dẻ | tab-dau-giuong-hat-de | Bàn đầu giường | active | Tab đầu giường làm từ gỗ cao su phủ màu hạt dẻ, có một ngăn kéo và một hộc mở. Kích thước 42 × 38 × 50 cm đủ đặt đèn ngủ, điện thoại và sách. | ∅ | ∅ | ∅ |
| Kệ Cạnh Giường Cánh Én | ke-canh-giuong-canh-en | Bàn đầu giường | active | Kệ cạnh giường có khung kim loại thanh mảnh và mặt gỗ công nghiệp chống xước. Sản phẩm rộng 38 cm, cao 52 cm, phù hợp đặt cạnh giường trong không gian hẹp. | ∅ | ∅ | ∅ |
| Bàn Đêm Ngăn Kín | ban-dem-ngan-kin | Bàn đầu giường | active | Bàn đêm dùng MDF chống ẩm phủ veneer, gồm hai ngăn kéo chạy ray giảm chấn. Kích thước khoảng 50 × 40 × 52 cm giúp cất gọn vật dụng cá nhân trước khi ngủ. | ∅ | ∅ | ∅ |
| Táp Treo Ánh Trăng | tap-treo-anh-trang | Bàn đầu giường | active | Táp treo được làm từ gỗ công nghiệp phủ laminate và gắn tường bằng bộ pát thép ẩn. Kích thước 45 × 35 × 25 cm giải phóng diện tích sàn và hỗ trợ vệ sinh dễ dàng. | ∅ | ∅ | ∅ |
| Bàn Ăn Đồng Nội | ban-an-dong-noi | Bàn ăn | active | Bàn ăn có mặt gỗ cao su ghép và bốn chân vuông liên kết giằng chắc chắn. Sản phẩm có hai màu hoàn thiện và hai cỡ mặt bàn 140 × 80 hoặc 180 × 90 cm, phục vụ từ bốn đến tám người. | ∅ | ∅ | ∅ |
| Mâm Bàn Quây Quần | mam-ban-quay-quan | Bàn ăn | active | Bàn tròn dùng mặt MDF phủ veneer sồi và chân trụ thép sơn tĩnh điện. Đường kính 110 cm phù hợp bốn người, giúp mọi vị trí ngồi dễ trò chuyện và gắp thức ăn. | ∅ | ∅ | ∅ |
| Bàn Tiệc Kéo Dài | ban-tiec-keo-dai | Bàn ăn | active | Bàn tiệc làm từ gỗ keo với kết cấu mặt bàn chắc chắn và bề mặt phủ dầu dễ chăm sóc. Phiên bản thường dài 160 cm, trong khi phiên bản kéo dài đạt 210 cm để phục vụ buổi họp mặt đông người. | ∅ | ∅ | ∅ |
| Bàn Chân Trụ Thiên Sơn | ban-chan-tru-thien-son | Bàn ăn | active | Bàn ăn sử dụng mặt gỗ dày phủ dầu kết hợp hai chân trụ bản rộng. Kích thước 220 × 95 × 75 cm tạo chỗ ngồi cho tám người và chịu được nhiều món ăn lớn. | ∅ | ∅ | ∅ |
| Ghế Ăn Lưng Nan | ghe-an-lung-nan | Ghế ăn | active | Ghế ăn làm từ gỗ cao su, lưng nan cong nhẹ và mặt ngồi bọc vải dễ vệ sinh. Kích thước khoảng 46 × 52 × 82 cm hỗ trợ tư thế ngồi trong các bữa ăn hằng ngày. | ∅ | ∅ | ∅ |
| Đôn Bàn Ăn Mầm Non | don-ban-an-mam-non | Ghế ăn | active | Đôn ăn có chân gỗ đặc và mặt ngồi tròn bọc nệm mỏng. Đường kính 36 cm, cao 45 cm, dễ xếp gọn dưới bàn hoặc dùng làm ghế phụ. | ∅ | ∅ | ∅ |
| Ghế Tựa Cánh Buồm | ghe-tua-canh-buom | Ghế ăn | active | Ghế tựa có khung thép sơn mờ, lưng và mặt ngồi bọc vải dệt bền. Chiều cao mặt ghế khoảng 46 cm, phù hợp với phần lớn bàn ăn cao 74–76 cm. | ∅ | ∅ | ∅ |
| Ghế Bọc Nệm Sườn Gỗ | ghe-boc-nem-suon-go | Ghế ăn | active | Ghế có sườn gỗ tần bì, lưng tựa ôm nhẹ và đệm mút bọc vải dày. Kích thước 50 × 56 × 84 cm mang lại chỗ ngồi rộng cho bàn ăn gia đình. | ∅ | ∅ | ∅ |
| Tủ Bếp Dưới Hương Sớm | tu-bep-duoi-huong-som | Tủ bếp | active | Tủ bếp dưới làm từ MDF lõi xanh phủ laminate, gồm hai khoang cánh và ba ngăn kéo. Kích thước module 120 × 60 × 82 cm dùng để cất nồi, chảo và dụng cụ nấu ăn. | ∅ | ∅ | ∅ |
| Kệ Bếp Treo Mây Trắng | ke-bep-treo-may-trang | Tủ bếp | active | Kệ bếp treo sử dụng gỗ công nghiệp chống ẩm với cánh nâng và bản lề giảm chấn. Kích thước 100 × 35 × 70 cm giúp lưu trữ bát đĩa mà không chiếm mặt sàn. | ∅ | ∅ | ∅ |
| Đảo Bếp Lưu Ly | dao-bep-luu-ly | Tủ bếp | active | Đảo bếp có thân MDF phủ laminate, mặt đá nhân tạo và hai ngăn tủ lớn. Kích thước khoảng 140 × 75 × 90 cm bổ sung mặt sơ chế và khu vực lưu trữ giữa bếp. | ∅ | ∅ | ∅ |
| Hệ Tủ Bếp Lam Giang | he-tu-bep-lam-giang | Tủ bếp | active | Hệ tủ gồm module trên và dưới bằng gỗ công nghiệp lõi xanh, bề mặt phủ acrylic dễ lau. Tổng chiều dài khoảng 300 cm, cung cấp khu vực chứa đồ, sơ chế và lắp thiết bị bếp đồng bộ. | ∅ | ∅ | ∅ |

## Bảng B — Variant

Giá sử dụng đơn vị đồng Việt Nam. Cột `sku` để trống nhằm dùng cơ chế tự sinh SKU duy nhất của hệ thống. “Loại option” là phân loại nghiệp vụ trong tài liệu: `size` và phần kích thước của `color+size` phải được cấu hình bằng type kỹ thuật `text` trên admin vì hệ thống chỉ hỗ trợ `text` và `color`.

| Product slug | Loại option | name/option | sku | price | stock_quantity | Test case |
|---|---|---|---|---:|---:|---|
| sofa-vom-may | color | Màu sắc: Xám sương |  | 12900000 | 8 | Multi-variant màu, giá thấp nhất |
| sofa-vom-may | color | Màu sắc: Nâu hạt dẻ |  | 13500000 | 5 | Multi-variant màu, giá khác |
| sofa-vom-may | color | Màu sắc: Xanh rêu |  | 14200000 | 3 | Multi-variant màu, giá khác |
| truong-ky-an-nhien | — | Phiên bản tiêu chuẩn |  | 7800000 | 12 | Giá thấp |
| ghe-dai-lam-son | — | Phiên bản tiêu chuẩn |  | 18500000 | 6 | Giá trung |
| di-vang-ha-vy | — | Phiên bản tiêu chuẩn |  | 31900000 | 2 | Giá cao |
| ban-thap-soi-tron | — | Phiên bản tiêu chuẩn |  | 1250000 | 20 | Giá thấp |
| ky-tra-song-diep | — | Phiên bản tiêu chuẩn |  | 3400000 | 14 | Giá trung thấp |
| mat-ban-nguyet-que | — | Phiên bản tiêu chuẩn |  | 6800000 | 7 | Giá trung cao |
| don-tra-hop-moc | — | Phiên bản tiêu chuẩn |  | 9900000 | 4 | Giá cao |
| ke-tivi-duong-chan-troi | — | Phiên bản tiêu chuẩn |  | 3200000 | 15 | Giá thấp |
| be-may-hinh-khoi | — | Phiên bản tiêu chuẩn |  | 5900000 | 10 | Giá trung thấp |
| tu-tv-canh-may | — | Phiên bản tiêu chuẩn |  | 11800000 | 4 | Giá cao |
| ke-man-hinh-bac-ha | — | Phiên bản tiêu chuẩn |  | 7600000 | 0 | Hết hàng |
| tu-trung-bay-o-cua | — | Phiên bản tiêu chuẩn |  | 4500000 | 13 | Giá thấp |
| gia-sach-bac-thang | — | Phiên bản tiêu chuẩn |  | 2100000 | 18 | Giá thấp nhất |
| he-ke-nep-gap | — | Phiên bản tiêu chuẩn |  | 8900000 | 7 | Giá trung |
| ruong-cua-lua-binh-minh | — | Phiên bản tiêu chuẩn |  | 14600000 | 3 | Giá cao |
| giuong-moc-tinh-lang | size | Kích thước: 140x200 |  | 8800000 | 10 | Multi-variant kích thước |
| giuong-moc-tinh-lang | size | Kích thước: 160x200 |  | 9800000 | 9 | Multi-variant kích thước |
| giuong-moc-tinh-lang | size | Kích thước: 180x200 |  | 11200000 | 5 | Multi-variant kích thước |
| phan-ngu-gio-noi | — | Phiên bản tiêu chuẩn |  | 6900000 | 11 | Giá thấp nhất |
| khung-giuong-dai-ngan | — | Phiên bản tiêu chuẩn |  | 17500000 | 5 | Giá trung |
| be-ngu-hoang-hon | — | Phiên bản tiêu chuẩn |  | 29800000 | 2 | Giá cao |
| tu-ao-canh-phang | size | Số cánh: 2 cánh |  | 6200000 | 12 | Multi-variant kích thước |
| tu-ao-canh-phang | size | Số cánh: 3 cánh |  | 7900000 | 8 | Multi-variant kích thước |
| tu-ao-canh-phang | size | Số cánh: 4 cánh |  | 10500000 | 4 | Multi-variant kích thước |
| hoc-ao-kinh-mo | — | Phiên bản tiêu chuẩn |  | 12400000 | 5 | Giá trung |
| buong-do-cua-truot | — | Phiên bản tiêu chuẩn |  | 19900000 | 3 | Giá trung cao |
| tu-dung-van-suong | — | Phiên bản tiêu chuẩn |  | 28500000 | 0 | Hết hàng |
| tab-dau-giuong-hat-de | — | Phiên bản tiêu chuẩn |  | 1150000 | 24 | Giá thấp |
| ke-canh-giuong-canh-en | — | Phiên bản tiêu chuẩn |  | 1850000 | 17 | Giá trung thấp |
| ban-dem-ngan-kin | — | Phiên bản tiêu chuẩn |  | 3600000 | 10 | Giá trung |
| tap-treo-anh-trang | — | Phiên bản tiêu chuẩn |  | 5900000 | 6 | Giá cao |
| ban-an-dong-noi | color+size | Màu sắc: Gỗ tự nhiên; Kích thước: 140x80 |  | 5600000 | 12 | Ma trận hai chiều |
| ban-an-dong-noi | color+size | Màu sắc: Gỗ tự nhiên; Kích thước: 180x90 |  | 7600000 | 7 | Ma trận hai chiều |
| ban-an-dong-noi | color+size | Màu sắc: Nâu óc chó; Kích thước: 140x80 |  | 6100000 | 8 | Ma trận hai chiều |
| ban-an-dong-noi | color+size | Màu sắc: Nâu óc chó; Kích thước: 180x90 |  | 8200000 | 4 | Ma trận hai chiều |
| mam-ban-quay-quan | — | Phiên bản tiêu chuẩn |  | 8900000 | 8 | Giá trung |
| ban-tiec-keo-dai | size | Kiểu bàn: Bản thường 160 cm |  | 13800000 | 7 | Multi-variant kích thước |
| ban-tiec-keo-dai | size | Kiểu bàn: Bản kéo dài 210 cm |  | 16800000 | 4 | Multi-variant kích thước |
| ban-chan-tru-thien-son | — | Phiên bản tiêu chuẩn |  | 27500000 | 2 | Giá cao |
| ghe-an-lung-nan | — | Phiên bản tiêu chuẩn |  | 980000 | 30 | Giá thấp |
| don-ban-an-mam-non | — | Phiên bản tiêu chuẩn |  | 540000 | 35 | Giá thấp nhất |
| ghe-tua-canh-buom | — | Phiên bản tiêu chuẩn |  | 2450000 | 18 | Giá trung |
| ghe-boc-nem-suon-go | — | Phiên bản tiêu chuẩn |  | 4900000 | 9 | Giá cao |
| tu-bep-duoi-huong-som | — | Phiên bản tiêu chuẩn |  | 8600000 | 10 | Giá thấp |
| ke-bep-treo-may-trang | — | Phiên bản tiêu chuẩn |  | 5200000 | 14 | Giá thấp nhất |
| dao-bep-luu-ly | — | Phiên bản tiêu chuẩn |  | 18900000 | 4 | Giá trung cao |
| he-tu-bep-lam-giang | — | Phiên bản tiêu chuẩn |  | 42000000 | 2 | Giá cao |

## Bảng C — Image generation brief

Bảng này chỉ dùng làm brief tạo ảnh, không phải field trong schema và không nhập vào form admin. Mỗi ảnh cần thể hiện trung thực một sản phẩm duy nhất; không thêm logo, chữ, watermark, người, thú cưng hoặc đồ nội thất khác che khuất cấu tạo chính.

| Product slug | Brief tạo ảnh |
|---|---|
| sofa-vom-may | Ảnh sản phẩm sofa ba chỗ phong cách đương đại, tổng thể dài và thấp, lưng tựa chia ba đệm lớn, tay vịn bo tròn dày vừa, chân gỗ thấp lộ nhẹ dưới thân. Khung gỗ cao su, bọc vải dệt lì có thớ mịn, đệm ngồi đầy nhưng không phồng quá mức; dựng riêng ba ảnh cùng thiết kế cho Xám sương, Nâu hạt dẻ và Xanh rêu. Góc máy ba phần tư từ phía trước ở tầm mắt ngồi, thấy rõ mặt trước và một cạnh bên; nền studio xám ấm nhạt, sàn mờ, ánh sáng cửa sổ tán xạ từ trái, bóng đổ mềm, ảnh dọc 4:5, toàn bộ sofa nằm trọn khung. |
| truong-ky-an-nhien | Trường kỷ hai chỗ có khung gỗ tần bì màu tự nhiên, lưng gỗ thanh ngang nhẹ, tay vịn mảnh nối liền chân, hai đệm ngồi và hai đệm lưng bọc vải be tháo rời. Hình dáng thanh thoát, rộng khoảng 160 cm, không trang trí cầu kỳ; vân gỗ và mối nối cần rõ nhưng tự nhiên. Chụp ba phần tư chính diện trên nền trắng ngà trung tính, ánh sáng ban ngày mềm, bóng tiếp xúc chân thật, ảnh dọc 4:5 và không đặt gối trang trí. |
| ghe-dai-lam-son | Ghế dài ba chỗ với khung kim loại đen mờ dạng chân thanh, thân ghế bọc vải xám than dày, tay vịn bo mềm và lưng tựa liền khối hơi ngả. Tỷ lệ khoảng 185 × 82 × 76 cm, khoảng hở dưới gầm rõ, đường may thẳng và tối giản. Chụp góc ba phần tư từ trước bên phải, nền studio bê tông sáng trung tính, ánh sáng lớn từ trái tạo khối nhẹ, ảnh 4:5, không phụ kiện. |
| di-vang-ha-vy | Đi-văng dài khoảng 225 cm, một đầu có tựa lưng cao và tay vịn cong, phần còn lại mở thành bề mặt nằm thư giãn; bọc nhung mờ màu xanh xám sâu, chân gỗ đặc màu nâu sẫm. Đệm liền có độ lún nhẹ, đường viền may sắc nét, cảm giác sang nhưng không bóng loáng. Chụp toàn thân góc ba phần tư thấp vừa, nền studio màu cát lạnh, ánh sáng xiên mềm làm rõ chất nhung, ảnh dọc 4:5, không người và không chăn gối. |
| ban-thap-soi-tron | Bàn trà hữu cơ như viên sỏi, mặt gỗ cao su ghép bo tròn không đối xứng, cạnh bàn dày vừa, ba chân gỗ trụ thuôn thấp, màu gỗ mật ong sáng. Tỷ lệ khoảng 80 × 55 × 38 cm, bề mặt phủ mờ và vân gỗ chạy tự nhiên. Góc máy ba phần tư hơi từ trên xuống để thấy rõ hình mặt bàn và chân, nền studio trắng xám, bóng mềm, ảnh 4:5, không đặt vật dụng trên bàn. |
| ky-tra-song-diep | Bộ hai bàn trà tròn lồng nhau, một bàn đường kính 60 cm cao hơn và một bàn 45 cm thấp hơn; mặt MDF phủ veneer sồi sáng, cạnh mỏng, chân thép đen mờ dạng vòng cung thanh. Sắp hai bàn chồng giao nhau vừa đủ để thấy rõ cả hai kích thước và cơ chế lồng gọn. Chụp góc ba phần tư hơi cao, nền studio ghi sáng, ánh sáng tán xạ đều, ảnh dọc 4:5, không đồ trang trí. |
| mat-ban-nguyet-que | Bàn trà chữ nhật bo góc dài khoảng 105 cm, mặt kính cường lực màu khói trong nhẹ, bên dưới là khung gỗ uốn cong giao nhau tạo hình mềm và chắc. Kính phải phản xạ vừa phải, nhìn xuyên thấy kết cấu khung nhưng không giống nhựa. Chụp ba phần tư từ trên xuống trên nền studio xám sáng, ánh sáng viền nhẹ làm rõ mép kính, ảnh 4:5, không vật thể đặt trên mặt. |
| don-tra-hop-moc | Bàn phụ dạng hộp vuông bằng gỗ keo màu nâu ấm, rộng khoảng 50 cm và cao 42 cm, một hộc mở xuyên phía trước để cất sách, cạnh bo nhẹ và chân đế âm tạo cảm giác nổi. Bề mặt phủ dầu mờ, vân gỗ rõ, kết cấu đơn giản và chắc. Chụp góc ba phần tư chính diện để thấy hộc và mặt bên, nền studio kem xám trung tính, ảnh 4:5, hộc để trống. |
| ke-tivi-duong-chan-troi | Kệ TV dài 180 cm, thân MDF laminate màu gỗ sồi sáng, hai hộc kín hai bên và khoang thiết bị mở ở giữa, chân thấp màu đen tạo đường ngang thanh thoát. Mặt trước phẳng, khe cánh đều, có lỗ đi dây kín đáo trong khoang giữa. Chụp chính diện lệch nhẹ để thấy chiều sâu 42 cm, nền studio xám nhạt, ánh sáng mềm từ trên trái, ảnh ngang 3:2 hoặc dọc 4:5 với toàn bộ kệ trong khung, không đặt TV. |
| be-may-hinh-khoi | Bệ TV dài 140 cm mang hình khối tối giản, gỗ công nghiệp melamine màu nâu tro, gồm một ngăn kéo rộng và một khoang mở, chân thép đen thấp chạy dạng khung. Các cạnh vuông gọn, tỷ lệ thấp và chắc, không tay nắm nổi. Chụp góc ba phần tư trước bên trái, nền studio trắng xám, ánh sáng đều, ảnh 4:5, không thiết bị điện tử. |
| tu-tv-canh-may | Tủ TV dài 200 cm, khung gỗ cao su màu tự nhiên, hai cánh bên đan sợi tổng hợp kiểu mây mắt nhỏ và khoang mở ở giữa, chân gỗ tròn hơi loe. Cánh đan cần đều, thoáng và nhìn thấy bóng tối nhẹ phía trong; tổng thể ấm áp nhưng hiện đại. Chụp chính diện ba phần tư, nền studio be lạnh, ánh sáng cửa sổ mềm, ảnh 4:5, không TV và không đồ trang trí. |
| ke-man-hinh-bac-ha | Kệ màn hình dài 160 cm bằng gỗ keo ghép phủ dầu nâu trung tính, hai ngăn kéo cánh phẳng, một hộc mở và rãnh đi dây phía sau; cạnh ngoài bo nhẹ. Chân gỗ thấp liền khối, vân gỗ khác nhau vừa phải giữa các tấm. Chụp góc ba phần tư hơi cao để thấy mặt trên và khoang chứa, nền studio ghi ấm, ảnh 4:5, không phụ kiện; hình ảnh sản phẩm vẫn bình thường dù dữ liệu tồn kho bằng 0. |
| tu-trung-bay-o-cua | Tủ trưng bày cao 180 cm và rộng 90 cm, MDF phủ veneer nâu sáng, ba tầng mở phía trên chia ô cân đối và hai ngăn cánh kín phía dưới. Thành tủ mảnh vừa, chân gỗ ngắn, tay nắm âm; các khoang hoàn toàn trống để thấy cấu tạo. Chụp gần chính diện lệch 15 độ, camera ngang giữa tủ để hạn chế méo phối cảnh, nền studio sáng, ảnh dọc 4:5. |
| gia-sach-bac-thang | Giá sách đứng cao 170 cm, khung thép đen mờ hình thang hơi tựa, năm tầng gỗ công nghiệp màu sồi sáng giảm dần độ sâu từ dưới lên. Kết cấu thanh, chân có đế phẳng, các tầng trống và thẳng. Chụp góc ba phần tư chính diện trên nền xám trắng, ánh sáng viền nhẹ tách khung thép, ảnh dọc 4:5, không sách hoặc cây cảnh. |
| he-ke-nep-gap | Hệ kệ rộng 120 cm bằng gỗ cao su sáng, các khoang vuông và chữ nhật lệch tầng tạo nhịp gấp khúc bất đối xứng nhưng cân bằng. Kết cấu mở cả hai mặt, tấm gỗ dày vừa, chốt kim loại không lộ rõ, không có lưng tủ. Chụp chính diện lệch nhẹ để thấy chiều sâu, nền studio xám rất nhạt, bóng mềm, ảnh 4:5, mọi khoang để trống. |
| ruong-cua-lua-binh-minh | Tủ thấp rộng 150 cm, cao 75 cm, gỗ công nghiệp laminate màu be xám, hai cánh cửa lùa phẳng với tay nắm âm dọc và chân đế gỗ thấp. Một cánh mở khoảng một phần ba để gợi rõ cơ chế trượt và các ngăn bên trong nhưng không che hình tổng thể. Chụp ba phần tư từ trước, nền studio sáng trung tính, ánh sáng mềm, ảnh 4:5, không đồ đặt trên mặt. |
| giuong-moc-tinh-lang | Giường khung gỗ cao su màu tự nhiên, đầu giường chữ nhật bọc vải be có đệm mỏng, nan giường chắc và chân thấp; hình dáng tối giản, cạnh khung bo nhẹ. Tạo ba ảnh cùng thiết kế cho kích thước lọt lòng 140 × 200, 160 × 200 và 180 × 200 cm; giữ camera, vật liệu và màu nhất quán, chỉ thay đổi tỷ lệ chiều rộng. Chụp ba phần tư từ cuối giường, nền phòng studio trống màu xám ấm, dùng nệm trắng trơn không chăn gối để thể hiện công năng, ảnh dọc 4:5. |
| phan-ngu-gio-noi | Phản ngủ bệ thấp cho nệm 140 × 200 cm, toàn bộ bằng gỗ keo ghép màu nâu sáng, đầu giường thấp dạng tấm phẳng và thành giường rộng như một viền bệ. Các góc bo tròn, chân ẩn, cảm giác gần sàn và chắc chắn. Chụp ba phần tư từ cuối giường trong studio tối giản, nệm trắng trơn, ánh sáng ban ngày dịu, ảnh 4:5, không bàn cạnh giường. |
| khung-giuong-dai-ngan | Khung giường 180 × 200 cm bằng thép sơn tĩnh điện đen mờ, đầu giường kết hợp tấm gỗ công nghiệp vân sáng và các thanh kim loại ngang, gầm cao khoảng 20 cm. Kết cấu phải thực tế, chân và thanh đỡ nệm rõ, không mang dáng giường bệnh. Chụp góc ba phần tư, đặt nệm trắng mỏng để vẫn thấy khung, nền studio xám sáng, ảnh 4:5. |
| be-ngu-hoang-hon | Giường bệ cho nệm 180 × 200 cm, bọc vải màu nâu hồng trầm toàn phần, đầu giường lớn có các múi dọc rộng, thành giường đệm dày và chân ẩn. Bề mặt vải lì, đường may cân đối, tổng thể êm nhưng không phồng quá mức. Chụp ba phần tư từ cuối giường, nệm trắng trơn, nền studio màu cát lạnh, ánh sáng xiên mềm, ảnh 4:5. |
| tu-ao-canh-phang | Tủ quần áo cánh phẳng bằng MDF chống ẩm phủ melamine màu sồi nhạt, cao khoảng 210 cm, sâu 58 cm, chân đế âm và tay nắm dọc tối giản. Tạo ba ảnh cùng ngôn ngữ thiết kế cho bản 2 cánh, 3 cánh và 4 cánh; tăng chiều rộng hợp lý, giữ chiều cao, chiều sâu, màu và tỷ lệ cánh nhất quán. Chụp gần chính diện lệch nhẹ, một cánh mở vừa đủ để thấy thanh treo và ngăn gấp, nền studio sáng, ảnh dọc 4:5. |
| hoc-ao-kinh-mo | Tủ áo rộng 120 cm, cao 200 cm, khung gỗ công nghiệp màu nâu tro, hai cánh kính mờ trong khung nhôm mảnh màu đen. Qua kính chỉ thấy bóng mờ của thanh treo và các tầng, không có quần áo cụ thể; tay nắm nhôm dọc gọn. Chụp chính diện lệch 10 độ, camera ngang giữa tủ, nền studio xám nhạt, ánh sáng tránh phản chiếu gắt, ảnh 4:5. |
| buong-do-cua-truot | Tủ áo cửa trượt rộng 180 cm, cao 220 cm, hai cánh laminate màu be sáng chạy trên ray nhôm giảm chấn, một cánh có dải gỗ nâu làm điểm nhấn. Cho một cánh trượt sang bên để lộ khoang treo và cụm ngăn chia trống, thể hiện rõ cơ chế tiết kiệm khoảng mở. Chụp gần chính diện, nền phòng studio sáng và trống, phối cảnh thẳng, ảnh dọc 4:5. |
| tu-dung-van-suong | Tủ đứng bốn cánh rộng 200 cm, cao 220 cm, gỗ công nghiệp lõi xanh phủ bề mặt xám sương mờ, tay nắm dài màu than và chân đế âm. Hai cánh giữa mở nhẹ để thấy hai khoang treo cùng cụm ngăn kéo, các khoang không chứa quần áo. Chụp chính diện lệch nhẹ, nền studio trắng xám, ánh sáng đều, ảnh 4:5; không thêm dấu hiệu “hết hàng” vào ảnh. |
| tab-dau-giuong-hat-de | Tab đầu giường nhỏ 42 × 38 × 50 cm bằng gỗ cao su màu hạt dẻ, một ngăn kéo cánh phẳng phía trên và một hộc mở phía dưới, bốn chân tròn ngắn. Tay nắm gỗ nhỏ, vân gỗ rõ, cạnh bo nhẹ. Chụp góc ba phần tư hơi cao trên nền studio sáng, hộc và mặt bàn để trống, bóng tiếp xúc mềm, ảnh 4:5. |
| ke-canh-giuong-canh-en | Kệ cạnh giường rộng 38 cm, mặt và một tầng dưới bằng gỗ công nghiệp màu sồi sáng, khung kim loại đen mờ thanh mảnh tạo chân chữ U. Tỷ lệ cao 52 cm, kết cấu thoáng, không ngăn kéo và không trang trí. Chụp ba phần tư chính diện trên nền trắng xám, ánh sáng tán xạ, ảnh 4:5, không đặt đèn hoặc sách. |
| ban-dem-ngan-kin | Bàn đầu giường rộng 50 cm bằng MDF phủ veneer nâu ấm, hai ngăn kéo không tay nắm với khe kéo âm, thân hộp gọn đặt trên bốn chân gỗ thuôn. Ray giảm chấn không cần lộ ra, khe ngăn đều và cạnh sắc vừa phải. Chụp góc ba phần tư hơi cao, nền studio be lạnh, ánh sáng mềm, ảnh 4:5, mặt bàn trống. |
| tap-treo-anh-trang | Táp đầu giường treo tường dạng hộp rộng 45 cm, cao 25 cm, sâu 35 cm, laminate màu xám trăng, một ngăn kéo cánh phẳng và pát thép hoàn toàn ẩn. Hiển thị sản phẩm gắn trên một mảng tường trơn, cách sàn khoảng 45 cm để thấy rõ trạng thái không chân. Chụp ba phần tư nhẹ, ánh sáng tự nhiên mềm, ảnh 4:5, không giường hoặc phụ kiện khác. |
| ban-an-dong-noi | Bàn ăn chữ nhật bốn chân vuông bằng gỗ cao su ghép, mặt bàn cạnh thẳng bo rất nhẹ, giằng chân chắc nhưng gọn. Tạo bốn ảnh cùng thiết kế cho ma trận Gỗ tự nhiên/Nâu óc chó và kích thước 140 × 80/180 × 90 cm; giữ nguyên góc máy, chỉ đổi đúng màu hoàn thiện và tỷ lệ chiều dài-rộng. Chụp ba phần tư hơi cao để thấy mặt và chân, nền studio xám ấm, ánh sáng cửa sổ mềm, ảnh 4:5, không ghế và không bộ đồ ăn. |
| mam-ban-quay-quan | Bàn ăn tròn đường kính 110 cm, mặt MDF veneer sồi sáng dày vừa, cạnh bo, chân trụ thép đen mờ loe thành đế tròn ổn định. Mặt bàn hoàn toàn trống, tâm trụ thẳng và tỷ lệ phù hợp bốn người. Chụp ba phần tư hơi cao, nền studio trắng xám, bóng mềm dưới đế, ảnh 4:5, không ghế. |
| ban-tiec-keo-dai | Bàn ăn gỗ keo màu nâu trung tính với chân vuông chắc, mặt bàn chia đường ghép kín đáo cho cơ chế mở rộng. Tạo một ảnh bản thường dài 160 cm và một ảnh bản kéo dài 210 cm; ở bản kéo dài cần thấy lá mở rộng nằm chính giữa nhưng bề mặt vẫn phẳng và liền mạch. Giữ cùng góc máy ba phần tư hơi cao, nền studio sáng, không ghế hoặc thức ăn, ảnh 4:5. |
| ban-chan-tru-thien-son | Bàn ăn lớn 220 × 95 × 75 cm, mặt gỗ nguyên khối ghép dày màu nâu mật ong, cạnh thẳng tự nhiên nhẹ, hai chân trụ bản rộng đặt lùi vào trong. Vân gỗ dài rõ, bề mặt phủ dầu mờ, kết cấu sang và nặng nhưng không thô. Chụp góc ba phần tư thấp vừa để nhấn chiều dài và chân trụ, nền studio xám lạnh, ảnh 4:5, không ghế. |
| ghe-an-lung-nan | Ghế ăn gỗ cao su màu tự nhiên, lưng tựa cong nhẹ gồm các nan dọc thanh, mặt ngồi bọc vải be phẳng và bốn chân thuôn. Tỷ lệ khoảng 46 × 52 × 82 cm, thanh lưng và mối nối thực tế, không có tay vịn. Chụp ba phần tư từ trước ở tầm mặt ghế, nền studio sáng, ảnh dọc 4:5, không bàn ăn. |
| don-ban-an-mam-non | Đôn ăn nhỏ có mặt tròn đường kính 36 cm bọc nệm vải xám sáng, bốn chân gỗ đặc màu tự nhiên nối bằng giằng ngang. Cao khoảng 45 cm, kết cấu gọn và dễ xếp, không lưng tựa. Chụp ba phần tư hơi cao trên nền trắng xám, ánh sáng mềm, ảnh 4:5, không phụ kiện. |
| ghe-tua-canh-buom | Ghế ăn không tay vịn, khung thép đen mờ thanh, lưng tựa mở rộng nhẹ như cánh buồm và mặt ngồi bọc vải xanh xám. Lưng và đệm có độ cong công thái học vừa phải, chân sau hơi nghiêng, tổng thể nhẹ. Chụp góc ba phần tư chính diện, nền studio xám nhạt, ánh sáng viền nhẹ, ảnh 4:5. |
| ghe-boc-nem-suon-go | Ghế ăn sườn gỗ tần bì màu nâu sáng, lưng tựa cong ôm vai bọc nệm và mặt ngồi dày bọc vải màu cát; không tay vịn. Kích thước khoảng 50 × 56 × 84 cm, chân sau nối liền lưng, đường may tinh gọn. Chụp ba phần tư từ trước, nền studio trung tính, ánh sáng cửa sổ mềm, ảnh dọc 4:5. |
| tu-bep-duoi-huong-som | Module tủ bếp dưới 120 × 60 × 82 cm, thân MDF lõi xanh phủ laminate xám sáng, hai khoang cánh bên trái và ba ngăn kéo bên phải, tay nắm thanh màu đen. Có mặt bàn phẳng màu đá xám nhạt nhưng không gắn bồn rửa hoặc bếp; chân đế âm màu tối. Chụp chính diện lệch nhẹ, nền studio sáng, tất cả cánh đóng, ảnh 4:5. |
| ke-bep-treo-may-trang | Module tủ bếp treo 100 × 35 × 70 cm, gỗ công nghiệp chống ẩm phủ trắng mờ, hai cánh nâng ngang với khe mở tối giản và bản lề ẩn. Hiển thị tủ gắn trên mảng tường trơn ở độ cao hợp lý, một cánh nâng mở khoảng 45 độ để thấy khoang bát đĩa trống. Chụp ba phần tư nhẹ, ánh sáng đều, ảnh 4:5, không có module bếp khác. |
| dao-bep-luu-ly | Đảo bếp độc lập 140 × 75 × 90 cm, thân MDF laminate màu xanh xám sâu, mặt đá nhân tạo trắng vân rất nhẹ nhô ra vừa phải, hai ngăn tủ lớn và ba ngăn kéo. Mặt sau có khoảng để hai ghế nhưng không đặt ghế trong ảnh; đường nét hiện đại, tay nắm âm. Chụp ba phần tư hơi cao, nền studio sáng, ảnh 4:5, mặt bàn hoàn toàn trống. |
| he-tu-bep-lam-giang | Hệ tủ bếp tuyến tính dài khoảng 300 cm gồm module dưới và module treo trên, thân gỗ công nghiệp lõi xanh, cánh acrylic xám nhạt mờ, mặt bàn đá sáng và khoảng tường giữa hai dãy. Bố cục có khoang chờ tủ lạnh, khoang bồn rửa và khoang bếp nhưng không đặt thiết bị mang thương hiệu; các đường module phải thẳng và tỷ lệ thực tế. Chụp toàn cảnh gần chính diện với phối cảnh kiến trúc thẳng, không gian studio bếp tối giản, ánh sáng ban ngày mềm, ảnh ngang 16:9. |

## Hướng dẫn nhập qua Admin Panel

1. Đăng nhập admin panel, vào **Products → Add New**.

2. Với từng dòng trong Bảng A, nhập phần **Thông tin** theo thứ tự:

   `name` → `slug` → `category` → `status` → `description` → `meta_title` → `focus_keyword` → `meta_description`.

   Chọn đúng category con trong dropdown. Với ba field SEO có ký hiệu `∅`, để trống hoàn toàn.

3. Mở tab **Thông số & chính sách** và chuyển phần dữ liệu có cấu trúc trong `description` sang đúng module:

   | Module | Cách lấy dữ liệu từ Bảng A |
   |---|---|
   | Kích thước tổng thể | Chép riêng cụm kích thước và đơn vị, ví dụ `210 × 88 × 78 cm`; không chép câu mô tả công năng phía sau. |
   | Vật liệu | Chép phần vật liệu/kết cấu, ví dụ `Khung gỗ cao su, vải dệt và đệm mút đàn hồi vừa`. |
   | Phong cách | Chỉ nhập khi Bảng A nêu rõ phong cách; không tự suy diễn từ tên sản phẩm. |
   | Xuất xứ | Để trống nếu nguồn dữ liệu không cung cấp. |
   | Giao hàng | Để trống nếu chưa có thời gian/phạm vi giao hàng đã xác nhận. |
   | Đổi trả và hủy đơn | Để trống nếu chưa có chính sách đã xác nhận. |
   | Chăm sóc | Chỉ nhập hướng dẫn cụ thể có trong nguồn; không dùng câu chung chung “tuân thủ hướng dẫn chăm sóc”. |
   | Lắp ráp | Để trống nếu chưa xác định giao nguyên kiện hay cần lắp ráp. |
   | Bảo hành | Để trống nếu chưa có thời hạn và phạm vi bảo hành đã xác nhận. |

   `description` vẫn giữ vai trò nội dung giới thiệu dài. Thông số/chính sách phải được nhập thêm vào module riêng để storefront không hiển thị **Chưa được cung cấp** cho dữ liệu vốn đã có. Không bịa các chính sách còn thiếu để lấp giao diện.

4. Nhấn **Tạo sản phẩm/Save**. Sau khi tạo thành công, hệ thống chuyển sang trang sửa và mở khóa tab **Biến thể** cùng **Hình ảnh**.

5. Với 35 sản phẩm đơn giản có `Loại option` là `—`:

   - Mở tab **Biến thể**.
   - Chọn **Thêm biến thể mới**.
   - Để trống SKU.
   - Nhập `Phiên bản tiêu chuẩn` vào **Tên biến thể**.
   - Nhập `price` và `stock_quantity` tương ứng trong Bảng B.
   - Nhấn **Thêm biến thể**.

6. Luồng option màu cho `sofa-vom-may`:

   - Trong tab **Biến thể**, mở phần cấu hình thuộc tính.
   - Tạo option tên `Màu sắc`, loại `color`.
   - Thêm ba giá trị:
     - `Xám sương` — hex `#B8BDC1`
     - `Nâu hạt dẻ` — hex `#795548`
     - `Xanh rêu` — hex `#66745B`
   - Ma trận ba màu xuất hiện ngay bên dưới phần cấu hình.
   - Nhập giá và tồn kho trực tiếp trên từng dòng theo Bảng B. Có thể dùng **Áp dụng cho tất cả** nếu các dòng dùng chung giá hoặc tồn kho, rồi sửa riêng dòng khác biệt.
   - Nhấn **Lưu và tạo 3 biến thể**. Hệ thống tự lưu cấu hình option trước khi tạo; không cần bấm **Lưu sản phẩm** hoặc mở modal ba lần.
   - Hệ thống tự suy ra tên variant từ lựa chọn màu.

7. Luồng option kích thước cho `giuong-moc-tinh-lang`, `tu-ao-canh-phang` và `ban-tiec-keo-dai`:

   - Tạo một option bằng type kỹ thuật `text`. Hệ thống không có type tên `size` hoặc `dimension`.
   - Với `giuong-moc-tinh-lang`, đặt tên option `Kích thước`; thêm các nhãn `140x200`, `160x200`, `180x200`.
   - Với `tu-ao-canh-phang`, đặt tên option `Số cánh`; thêm các nhãn `2 cánh`, `3 cánh`, `4 cánh`.
   - Với `ban-tiec-keo-dai`, đặt tên option `Kiểu bàn`; thêm các nhãn `Bản thường 160 cm`, `Bản kéo dài 210 cm`.
   - Các nhãn này là lựa chọn bán hàng trong `variant_options`, không phải số đo mô hình.
   - Nhập giá và tồn kho cho từng dòng trong ma trận theo Bảng B, sau đó nhấn **Lưu và tạo biến thể**. Hệ thống tự lưu option và ghép tên variant từ lựa chọn.

8. Luồng ma trận hai chiều cho `ban-an-dong-noi`:

   - Tạo option `Màu sắc`, type `color`, gồm:
     - `Gỗ tự nhiên` — hex `#C9A46C`
     - `Nâu óc chó` — hex `#6B4935`
   - Tạo option `Kích thước`, type `text`, gồm `140x80` và `180x90`.
   - Ma trận bốn tổ hợp xuất hiện ngay sau khi nhập đủ giá trị option.
   - Nhập trực tiếp `price` và `stock_quantity` của từng tổ hợp theo Bảng B. Có thể áp dụng giá/tồn chung trước rồi chỉnh các dòng khác biệt.
   - Nhấn **Lưu và tạo 4 biến thể**; hệ thống tự lưu cấu hình option trước khi tạo.
   - Không tạo hai variant có cùng một tổ hợp màu và kích thước.

9. Với hai sản phẩm hết hàng:

   - `ke-man-hinh-bac-ha`
   - `tu-dung-van-suong`

   Đảm bảo mọi variant vẫn bật **Đang hoạt động** nhưng có `stock_quantity = 0`. Không chuyển sản phẩm sang `archived`.

10. Hình ảnh không bắt buộc trong luồng tạo. Nếu cần kiểm thử card/listing có ảnh, vào tab **Hình ảnh** sau khi lưu và chọn asset thật từ thư viện media; không nhập URL giả.

   - **Phạm vi ảnh** và **Ảnh đại diện** là hai cấu hình độc lập.
   - Chọn **Ảnh dùng chung** cho ảnh bối cảnh/góc tổng quát cần xuất hiện cùng mọi phiên bản.
   - Chọn một phiên bản cụ thể cho ảnh thể hiện đúng màu/kích thước của phiên bản đó.
   - Chọn riêng đúng một ảnh bằng **Đặt làm ảnh đại diện** để dùng trên card/listing và SEO. Ảnh đại diện vẫn giữ nguyên phạm vi ảnh đã chọn.
   - Khi khách chọn phiên bản, gallery hiển thị `ảnh riêng của phiên bản + ảnh dùng chung`; ảnh riêng của phiên bản khác không xuất hiện.

11. Kiểm tra storefront:

   - Filter lần lượt theo đủ 10 category con.
   - Sort tăng/giảm theo giá; giá dùng `min_price` được hệ thống đồng bộ từ variant active.
   - Tìm kiếm bằng các từ như `Vòm`, `Cánh Mây`, `Đường Chân Trời`, `Gió Nội`, `Lưu Ly`.
   - Xác nhận hai sản phẩm tồn kho 0 hiển thị trạng thái hết hàng và không cho mua.
   - Xác nhận `sofa-vom-may` cho chọn đủ ba màu, mỗi màu hiện đúng giá và tồn kho.
   - Xác nhận ba sản phẩm option kích thước hiển thị đủ nhãn và giá tương ứng.
   - Xác nhận `ban-an-dong-noi` có đủ bốn tổ hợp của ma trận hai chiều.

> Model 3D không nằm trong phạm vi bộ data này — cần thực hiện thủ công qua workflow Sửa biến thể → Tải mô hình 3D cho ít nhất 1-2 variant trước khi demo Room Planner.
