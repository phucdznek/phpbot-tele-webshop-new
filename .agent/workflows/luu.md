---
description: Lưu lại tiến độ, tổng quan công việc vào file HISTORY.md để ghi nhớ.
---

Khi người dùng (Cậu Phúc) nhập lệnh `/luu`, bạn (AI) PHẢI thực hiện các bước sau:

1. Đọc lướt qua các công việc bạn vừa thực hiện cùng với Cậu Phúc trong các đoạn chat gần nhất.
2. Mở (view) file `c:\xampp\htdocs\botphp\HISTORY.md` để xem định dạng.
3. Chỉnh sửa (edit) file `HISTORY.md` và THÊM LÊN ĐẦU (ngay dưới phần mô tả chính) một mục lưu trữ mới với định dạng:
   - **Ngày/Tháng/Năm:** Lấy ngày giờ hiện tại.
   - **Thao tác cuối cùng:** Ghi rõ file cuối cùng vừa chỉnh sửa hoặc đoạn lệnh cuối cùng vừa làm.
   - **Công việc đã hoàn thành:** Liệt kê những task, sửa lỗi, code mới đã làm được.
   - **Kế hoạch tiếp theo (đang dở dang):** Nếu đang làm dở, ghi lại bước tiếp theo cần làm.
4. Thông báo cho Cậu Phúc biết là đã lưu lịch sử thành công.
5. Hiển thị danh sách file (trong trường hợp này là `HISTORY.md`) cần upload/commit.

**Lưu ý:** TUYỆT ĐỐI không được tự ý ghi vào file HISTORY.md khi chưa được Cậu Phúc ra lệnh `/luu`.
