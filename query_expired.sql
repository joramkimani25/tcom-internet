SELECT s.id, c.name, c.phone_number, p.title AS plan_name, s.end_date, s.bill_to, s.price 
FROM services s 
JOIN customers c ON s.customer_id=c.id 
LEFT JOIN plans p ON s.plan_id=p.id 
WHERE s.status LIKE '%Expired%' 
ORDER BY s.end_date DESC LIMIT 10;

SELECT COUNT(*) as total_expired FROM services WHERE status LIKE '%Expired%';
SELECT COUNT(*) as total_active FROM services WHERE status LIKE '%Active%';

SELECT s.id, c.name, c.phone_number, p.title AS plan_name, s.end_date, s.bill_to, s.price,
  COALESCE((SELECT SUM(b.amount) FROM balances b WHERE b.balanceable_type='App\\Models\\Customer' AND b.balanceable_id=c.id), 0) as balance
FROM services s 
JOIN customers c ON s.customer_id=c.id 
LEFT JOIN plans p ON s.plan_id=p.id 
WHERE s.status LIKE '%Expired%' 
ORDER BY s.end_date DESC LIMIT 5;
