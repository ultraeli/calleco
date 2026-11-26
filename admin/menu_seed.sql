INSERT INTO products (product_name, category, unit_price, cost_price, stock_quantity, reorder_level)
SELECT d.product_name, d.category, d.unit_price, d.cost_price, d.stock_quantity, d.reorder_level
FROM (
    -- Coffee Latte
    SELECT 'Caramel Macchiato' AS product_name, 'Coffee Latte' AS category, 89.00 AS unit_price, 45.00 AS cost_price, 42 AS stock_quantity, 8 AS reorder_level
    UNION ALL SELECT 'French Vanilla', 'Coffee Latte', 89.00, 45.00, 38, 8
    UNION ALL SELECT 'Salted Caramel', 'Coffee Latte', 89.00, 45.00, 31, 8
    UNION ALL SELECT 'Matcha', 'Coffee Latte', 89.00, 45.00, 4, 8
    UNION ALL SELECT 'Biscoff', 'Coffee Latte', 89.00, 46.00, 27, 8
    UNION ALL SELECT 'Chocolate', 'Coffee Latte', 89.00, 44.00, 35, 8
    UNION ALL SELECT 'Hazelnut', 'Coffee Latte', 89.00, 45.00, 22, 8
    UNION ALL SELECT 'Caramel', 'Coffee Latte', 89.00, 44.00, 40, 8

    -- Fruit Series
    UNION ALL SELECT 'Strawberry', 'Fruit Series', 85.00, 40.00, 33, 6
    UNION ALL SELECT 'Blueberry', 'Fruit Series', 85.00, 40.00, 29, 6
    UNION ALL SELECT 'Lychee', 'Fruit Series', 85.00, 39.00, 18, 6
    UNION ALL SELECT 'Green Apple', 'Fruit Series', 85.00, 39.00, 5, 6
    UNION ALL SELECT 'Melon', 'Fruit Series', 85.00, 38.00, 24, 6
    UNION ALL SELECT 'Lemon Iced Tea', 'Fruit Series', 85.00, 35.00, 47, 6

    -- Milk Tea
    UNION ALL SELECT 'Okinawa', 'Milk Tea', 79.00, 37.00, 52, 10
    UNION ALL SELECT 'Winter Melon', 'Milk Tea', 79.00, 36.00, 44, 10
    UNION ALL SELECT 'Cookies n Cream', 'Milk Tea', 79.00, 38.00, 36, 10
    UNION ALL SELECT 'Brown Sugar', 'Milk Tea', 79.00, 37.00, 58, 10
    UNION ALL SELECT 'Chocolate', 'Milk Tea', 79.00, 36.00, 30, 10
    UNION ALL SELECT 'Taro', 'Milk Tea', 79.00, 36.00, 9, 10

    -- Frappe
    UNION ALL SELECT 'Cheese Cake', 'Frappe', 99.00, 49.00, 20, 6
    UNION ALL SELECT 'Cookies n Cream', 'Frappe', 99.00, 48.00, 26, 6
    UNION ALL SELECT 'Matcha', 'Frappe', 99.00, 48.00, 14, 6
    UNION ALL SELECT 'Java Chip', 'Frappe', 99.00, 49.00, 31, 6
    UNION ALL SELECT 'Strawberry', 'Frappe', 99.00, 47.00, 17, 6
    UNION ALL SELECT 'Chocolate', 'Frappe', 99.00, 47.00, 28, 6
    UNION ALL SELECT 'Biscoff', 'Frappe', 99.00, 50.00, 3, 6

    -- Appetizers & Snacks
    UNION ALL SELECT 'Fries', 'Appetizers & Snacks', 109.00, 55.00, 36, 8
    UNION ALL SELECT 'Nachos - Solo', 'Appetizers & Snacks', 88.00, 42.00, 28, 8
    UNION ALL SELECT 'Nachos - For sharing', 'Appetizers & Snacks', 188.00, 94.00, 15, 5
    UNION ALL SELECT 'Fries with chicken poppers', 'Appetizers & Snacks', 188.00, 92.00, 12, 5
    UNION ALL SELECT 'Siomai (7 pcs)', 'Appetizers & Snacks', 79.00, 39.00, 40, 10
    UNION ALL SELECT 'Chicken Poppers', 'Appetizers & Snacks', 138.00, 68.00, 19, 6

    -- Waffle
    UNION ALL SELECT 'Classic', 'Waffle', 139.00, 68.00, 25, 6
    UNION ALL SELECT 'Strawberry', 'Waffle', 149.00, 73.00, 16, 5
    UNION ALL SELECT 'Chocolate', 'Waffle', 149.00, 72.00, 21, 5
    UNION ALL SELECT 'Caramel', 'Waffle', 149.00, 72.00, 8, 5

    -- Rice Meals
    UNION ALL SELECT 'Siomai Rice', 'Rice Meals', 69.00, 34.00, 45, 10
    UNION ALL SELECT 'Chicken poppers', 'Rice Meals', 99.00, 48.00, 33, 8
    UNION ALL SELECT 'Lumpia', 'Rice Meals', 89.00, 43.00, 27, 8
    UNION ALL SELECT 'Chicken fillet', 'Rice Meals', 99.00, 48.00, 38, 8
    UNION ALL SELECT 'Spam', 'Rice Meals', 99.00, 50.00, 6, 8

    -- Empanada
    UNION ALL SELECT 'Cheesy Chicken Adobo', 'Empanada', 48.00, 23.00, 55, 12
    UNION ALL SELECT 'Creamy Spinach', 'Empanada', 48.00, 22.00, 41, 12
    UNION ALL SELECT 'Mexican Beef', 'Empanada', 48.00, 23.00, 34, 12
    UNION ALL SELECT 'Peach Mango', 'Empanada', 48.00, 22.00, 10, 12
    UNION ALL SELECT 'Spicy Jalapeno', 'Empanada', 48.00, 22.00, 48, 12
) AS d
WHERE NOT EXISTS (
    SELECT 1 FROM products p
    WHERE p.product_name = d.product_name AND p.category = d.category
);
