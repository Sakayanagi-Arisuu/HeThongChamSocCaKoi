import express from "express";
import db from "../database/connection.js";

const router = express.Router();

// Lấy danh sách cá Koi
router.get("/", async (req, res) => {
  const [rows] = await db.query("SELECT * FROM koi");
  res.json(rows);
});

// Thêm cá Koi mới
router.post("/", async (req, res) => {
  const { name, age, color, price } = req.body;
  await db.query("INSERT INTO koi (name, age, color, price) VALUES (?, ?, ?, ?)", [name, age, color, price]);
  res.json({ message: "Thêm cá Koi thành công" });
});

// Cập nhật cá Koi
router.put("/:id", async (req, res) => {
  const { name, age, color, price } = req.body;
  await db.query("UPDATE koi SET name=?, age=?, color=?, price=? WHERE id=?", [name, age, color, price, req.params.id]);
  res.json({ message: "Cập nhật cá Koi thành công" });
});

// Xóa cá Koi
router.delete("/:id", async (req, res) => {
  await db.query("DELETE FROM koi WHERE id=?", [req.params.id]);
  res.json({ message: "Đã xóa cá Koi" });
});

export default router;
