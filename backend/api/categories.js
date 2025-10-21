import express from "express";
import db from "../database/connection.js";

const router = express.Router();

router.get("/", async (req, res) => {
  const [rows] = await db.query("SELECT * FROM categories");
  res.json(rows);
});

router.post("/", async (req, res) => {
  const { name } = req.body;
  await db.query("INSERT INTO categories (name) VALUES (?)", [name]);
  res.json({ message: "Thêm danh mục thành công" });
});

export default router;
