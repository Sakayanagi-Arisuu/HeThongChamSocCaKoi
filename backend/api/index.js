import express from "express";
import koiRoutes from "./koi.js";
import userRoutes from "./users.js";
import categoryRoutes from "./categories.js";
import cartRoutes from "./cart.js";
import paymentRoutes from "./payment.js";
import authRoutes from "./auth.js";

const router = express.Router();

router.use("/koi", koiRoutes);
router.use("/users", userRoutes);
router.use("/categories", categoryRoutes);
router.use("/cart", cartRoutes);
router.use("/payment", paymentRoutes);
router.use("/auth", authRoutes);

export default router;
