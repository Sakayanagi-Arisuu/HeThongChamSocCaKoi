-- Tracking flow refinement for demo ecommerce behavior.
-- 1) Shipped = in transit.
-- 2) Delivered = delivered to buyer, waiting for buyer confirmation/dispute.
-- 3) Koi/packing checks must happen before handover to carrier.

ALTER TABLE Orders
    MODIFY Status VARCHAR(50) DEFAULT 'Pending';

UPDATE OrderTrackingEvent health
JOIN (
    SELECT OrderID, MIN(EventTime) AS HandoverTime
    FROM OrderTrackingEvent
    WHERE StatusCode IN ('Shipped', 'handover')
       OR EventType = 'shipping'
    GROUP BY OrderID
) ship ON ship.OrderID = health.OrderID
SET
    health.EventTime = DATE_SUB(ship.HandoverTime, INTERVAL 2 MINUTE),
    health.StatusCode = COALESCE(NULLIF(health.StatusCode, ''), 'koi_health_checked')
WHERE health.EventType IN ('koi_health', 'koi_care', 'fulfillment')
  AND health.EventTime > ship.HandoverTime;

UPDATE OrderTrackingEvent
SET StatusCode = 'handover'
WHERE StatusCode = 'Shipped'
  AND EventType = 'shipping';
