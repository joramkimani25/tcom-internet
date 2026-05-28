<?php
/**
 * PlanManager Class
 * 
 * Handles internet plan operations, upgrades, downgrades, and billing calculations
 * for TonyComm Customer Portal
 */

class PlanManager {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Get all active internet plans
     */
    public function getAllPlans($activeOnly = true) {
        $sql = "SELECT * FROM internet_plans";
        if ($activeOnly) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY sort_order, speed_mbps";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get plan by ID
     */
    public function getPlanById($planId) {
        $stmt = $this->pdo->prepare("SELECT * FROM internet_plans WHERE id = ?");
        $stmt->execute([$planId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get customer's current plan
     */
    public function getCustomerCurrentPlan($customerId) {
        $stmt = $this->pdo->prepare("
            SELECT s.*, p.* 
            FROM services s 
            LEFT JOIN internet_plans p ON s.plan_internet_id = p.id 
            WHERE s.customer_id = ? AND (s.status = 'active' OR JSON_UNQUOTE(JSON_EXTRACT(s.status, '$')) = 'active')
            ORDER BY s.created_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$customerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get available upgrade options for customer
     */
    public function getUpgradeOptions($customerId) {
        $currentPlan = $this->getCustomerCurrentPlan($customerId);
        if (!$currentPlan || !$currentPlan['plan_internet_id']) {
            return $this->getAllPlans();
        }
        
        $stmt = $this->pdo->prepare("
            SELECT * FROM internet_plans 
            WHERE is_active = 1 AND speed_mbps > ? 
            ORDER BY speed_mbps
        ");
        $stmt->execute([$currentPlan['speed_mbps'] ?? 0]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get available downgrade options for customer
     */
    public function getDowngradeOptions($customerId) {
        $currentPlan = $this->getCustomerCurrentPlan($customerId);
        if (!$currentPlan || !$currentPlan['plan_internet_id']) {
            return [];
        }
        
        $stmt = $this->pdo->prepare("
            SELECT * FROM internet_plans 
            WHERE is_active = 1 AND speed_mbps < ? 
            ORDER BY speed_mbps DESC
        ");
        $stmt->execute([$currentPlan['speed_mbps'] ?? 0]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Request plan change (upgrade/downgrade)
     */
    public function requestPlanChange($customerId, $serviceId, $newPlanId, $effectiveDate = null, $customerNotes = '') {
        try {
            // Get current plan
            $currentPlan = $this->getCustomerCurrentPlan($customerId);
            if (!$currentPlan) {
                return ['success' => false, 'message' => 'No active service found'];
            }
            
            // Get new plan details
            $newPlan = $this->getPlanById($newPlanId);
            if (!$newPlan) {
                return ['success' => false, 'message' => 'Invalid plan selected'];
            }
            
            // Determine change type
            $changeType = $newPlan['speed_mbps'] > $currentPlan['speed_mbps'] ? 'upgrade' : 'downgrade';
            
            // Set effective date (default to next month if not specified)
            if (!$effectiveDate) {
                $effectiveDate = date('Y-m-01', strtotime('+1 month'));
            }
            
            // Calculate prorated amount
            $proratedAmount = $this->calculateProratedAmount(
                $currentPlan['price'] ?? $currentPlan['monthly_price'] ?? 0, 
                $newPlan['monthly_price'], 
                $effectiveDate
            );
            
            // Check for existing pending requests
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM plan_change_requests 
                WHERE customer_id = ? AND service_id = ? AND status IN ('pending', 'approved', 'processing')
            ");
            $stmt->execute([$customerId, $serviceId]);
            
            if ($stmt->fetchColumn() > 0) {
                return ['success' => false, 'message' => 'You already have a pending plan change request'];
            }
            
            // Insert change request
            $stmt = $this->pdo->prepare("
                INSERT INTO plan_change_requests 
                (customer_id, service_id, current_plan_id, requested_plan_id, change_type, 
                 effective_date, customer_notes, prorated_amount) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $result = $stmt->execute([
                $customerId,
                $serviceId,
                $currentPlan['plan_internet_id'] ?? $currentPlan['id'] ?? 0,
                $newPlanId,
                $changeType,
                $effectiveDate,
                $customerNotes,
                $proratedAmount
            ]);
            
            if ($result) {
                // Send notification (you can implement this)
                $this->sendPlanChangeNotification($customerId, $changeType, $currentPlan['name'], $newPlan['name']);
                
                return [
                    'success' => true, 
                    'message' => 'Plan change request submitted successfully',
                    'request_id' => $this->pdo->lastInsertId(),
                    'change_type' => $changeType,
                    'prorated_amount' => $proratedAmount,
                    'effective_date' => $effectiveDate
                ];
            }
            
            return ['success' => false, 'message' => 'Failed to submit request'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }
    
    /**
     * Calculate prorated amount for plan changes
     */
    public function calculateProratedAmount($currentPrice, $newPrice, $effectiveDate) {
        $priceDifference = $newPrice - $currentPrice;
        
        // If effective date is next month, no prorating needed
        $effectiveMonth = date('Y-m', strtotime($effectiveDate));
        $nextMonth = date('Y-m', strtotime('+1 month'));
        
        if ($effectiveMonth >= $nextMonth) {
            return 0; // No prorating, change applies from next billing cycle
        }
        
        // Calculate prorated days if changing mid-month
        $daysInMonth = date('t', strtotime($effectiveDate));
        $remainingDays = $daysInMonth - date('j', strtotime($effectiveDate)) + 1;
        $proratedAmount = ($priceDifference * $remainingDays) / $daysInMonth;
        
        return round($proratedAmount, 2);
    }
    
    /**
     * Get customer's plan change history
     */
    public function getCustomerPlanChangeHistory($customerId) {
        $stmt = $this->pdo->prepare("
            SELECT pcr.*, 
                   cp.name as current_plan_name, cp.speed_mbps as current_speed,
                   rp.name as requested_plan_name, rp.speed_mbps as requested_speed
            FROM plan_change_requests pcr
            LEFT JOIN internet_plans cp ON pcr.current_plan_id = cp.id
            LEFT JOIN internet_plans rp ON pcr.requested_plan_id = rp.id
            WHERE pcr.customer_id = ?
            ORDER BY pcr.request_date DESC
        ");
        $stmt->execute([$customerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get pending plan change requests (for admin)
     */
    public function getPendingRequests() {
        $stmt = $this->pdo->prepare("
            SELECT pcr.*, c.name as customer_name, c.phone_number,
                   cp.name as current_plan_name, cp.speed_mbps as current_speed,
                   rp.name as requested_plan_name, rp.speed_mbps as requested_speed
            FROM plan_change_requests pcr
            LEFT JOIN customers c ON pcr.customer_id = c.id
            LEFT JOIN internet_plans cp ON pcr.current_plan_id = cp.id
            LEFT JOIN internet_plans rp ON pcr.requested_plan_id = rp.id
            WHERE pcr.status IN ('pending', 'approved')
            ORDER BY pcr.request_date ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Process plan change (admin function)
     */
    public function processPlanChange($requestId, $adminId, $status = 'approved', $adminNotes = '') {
        try {
            $this->pdo->beginTransaction();
            
            // Get request details
            $stmt = $this->pdo->prepare("SELECT * FROM plan_change_requests WHERE id = ?");
            $stmt->execute([$requestId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$request) {
                throw new Exception('Request not found');
            }
            
            if ($status === 'approved') {
                // Update service with new plan
                $newPlan = $this->getPlanById($request['requested_plan_id']);
                
                $stmt = $this->pdo->prepare("
                    UPDATE services 
                    SET plan_id = ?, plan_price = ?, plan_name = ?, plan_speed_mbps = ?,
                        is_premium = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $request['requested_plan_id'],
                    $newPlan['monthly_price'],
                    $newPlan['name'],
                    $newPlan['speed_mbps'],
                    $newPlan['is_premium'],
                    $request['service_id']
                ]);
                
                // Create prorated invoice if needed
                if ($request['prorated_amount'] != 0) {
                    $this->createProratedInvoice($request);
                }
            }
            
            // Update request status
            $stmt = $this->pdo->prepare("
                UPDATE plan_change_requests 
                SET status = ?, admin_notes = ?, processed_by = ?, processed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $adminNotes, $adminId, $requestId]);
            
            $this->pdo->commit();
            
            // Send notification to customer
            $this->sendStatusUpdateNotification($request['customer_id'], $status, $request);
            
            return ['success' => true, 'message' => 'Plan change processed successfully'];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'message' => 'Error processing request: ' . $e->getMessage()];
        }
    }
    
    /**
     * Create prorated invoice for plan changes
     */
    private function createProratedInvoice($request) {
        $stmt = $this->pdo->prepare("
            INSERT INTO invoices (services_id, invoice_amount, invoice_date, due_date, invoice_details)
            VALUES (?, ?, NOW(), ?, ?)
        ");
        
        $dueDate = date('Y-m-d', strtotime('+7 days'));
        $details = "Plan change prorated amount - " . 
                  ($request['change_type'] === 'upgrade' ? 'Upgrade' : 'Downgrade') . 
                  " fee";
        
        $stmt->execute([
            $request['service_id'],
            abs($request['prorated_amount']),
            $dueDate,
            $details
        ]);
    }
    
    /**
     * Send plan change notification (placeholder)
     */
    private function sendPlanChangeNotification($customerId, $changeType, $currentPlan, $newPlan) {
        // Implement SMS/Email notification here
        error_log("Plan change notification: Customer $customerId requested $changeType from $currentPlan to $newPlan");
    }
    
    /**
     * Send status update notification (placeholder)
     */
    private function sendStatusUpdateNotification($customerId, $status, $request) {
        // Implement SMS/Email notification here
        error_log("Plan change status update: Customer $customerId request $status");
    }
    
    /**
     * Get plan comparison data
     */
    public function getPlanComparison($currentPlanId = null) {
        $plans = $this->getAllPlans();
        $comparison = [];
        
        foreach ($plans as $plan) {
            $features = json_decode($plan['features'], true) ?? [];
            $comparison[] = [
                'id' => $plan['id'],
                'name' => $plan['name'],
                'speed' => $plan['speed_mbps'],
                'price' => $plan['monthly_price'],
                'features' => $features,
                'is_premium' => $plan['is_premium'],
                'is_current' => ($currentPlanId && $plan['id'] == $currentPlanId),
                'savings_vs_current' => 0 // Will be calculated based on current plan
            ];
        }
        
        return $comparison;
    }
}
?>