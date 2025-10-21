import express from "express";
import bcrypt from "bcrypt";
import jwt from "jsonwebtoken";
import db from "../database/connection.js";

const router = express.Router();

// 🔹 Hàm tạo token JWT
function generateToken(user) {
  return jwt.sign(
    { id: user.UserID, role: user.Role },
    "SECRET_KEY",
    { expiresIn: "1d" }
  );
}

// 🔸 Đăng ký tài khoản cục bộ (local)
router.post("/register", async (req, res) => {
  const { username, email, password, fullname } = req.body;
  try {
    const [existing] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
    if (existing.length > 0)
      return res.status(400).json({ message: "Email đã tồn tại!" });

    const hashed = await bcrypt.hash(password, 10);
    await db.query(
      "INSERT INTO Users (Username, FullName, Email, PasswordHash, AuthProvider) VALUES (?, ?, ?, ?, 'local')",
      [username, fullname, email, hashed]
    );
    res.json({ message: "Đăng ký thành công!" });
  } catch (error) {
    console.error(error);
    res.status(500).json({ message: "Lỗi server khi đăng ký." });
  }
});

// 🔸 Đăng nhập (local)
router.post("/login", async (req, res) => {
  const { email, password } = req.body;
  try {
    const [rows] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
    if (rows.length === 0)
      return res.status(401).json({ message: "Email không tồn tại" });

    const user = rows[0];
    if (user.AuthProvider !== "local")
      return res.status(400).json({ message: "Tài khoản này dùng đăng nhập xã hội." });

    const valid = await bcrypt.compare(password, user.PasswordHash);
    if (!valid) return res.status(401).json({ message: "Sai mật khẩu" });

    const token = generateToken(user);
    res.json({ message: "Đăng nhập thành công", token, user });
  } catch (error) {
    console.error(error);
    res.status(500).json({ message: "Lỗi server khi đăng nhập." });
  }
});

// 🔹 Đăng nhập Google
router.post("/google", async (req, res) => {
  const { email, fullname, providerId, avatar } = req.body;
  try {
    const [rows] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
    let user;

    if (rows.length === 0) {
      // Nếu chưa có, tạo mới
      await db.query(
        "INSERT INTO Users (FullName, Email, AuthProvider, ProviderID, AvatarURL) VALUES (?, ?, 'google', ?, ?)",
        [fullname, email, providerId, avatar]
      );
      const [newUser] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
      user = newUser[0];
    } else {
      user = rows[0];
    }

    const token = generateToken(user);
    res.json({ message: "Đăng nhập Google thành công", token, user });
  } catch (error) {
    console.error(error);
    res.status(500).json({ message: "Lỗi đăng nhập Google." });
  }
});

// 🔹 Đăng nhập Facebook
router.post("/facebook", async (req, res) => {
  const { email, fullname, providerId, avatar } = req.body;
  try {
    const [rows] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
    let user;

    if (rows.length === 0) {
      await db.query(
        "INSERT INTO Users (FullName, Email, AuthProvider, ProviderID, AvatarURL) VALUES (?, ?, 'facebook', ?, ?)",
        [fullname, email, providerId, avatar]
      );
      const [newUser] = await db.query("SELECT * FROM Users WHERE Email=?", [email]);
      user = newUser[0];
    } else {
      user = rows[0];
    }

    const token = generateToken(user);
    res.json({ message: "Đăng nhập Facebook thành công", token, user });
  } catch (error) {
    console.error(error);
    res.status(500).json({ message: "Lỗi đăng nhập Facebook." });
  }
});

export default router;
