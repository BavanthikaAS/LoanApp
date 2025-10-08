<?php
/**
 * Enhanced AI Validation Viewer
 * 
 * Provides better visualization and interaction for AI validation results
 */

class AIValidationViewer {
    
    /**
     * Parse AI validation result and extract structured data
     */
    static function parseAIResult($ai_result) {
        if (empty($ai_result)) {
            return null;
        }
        
        // Try to extract JSON from the result
        preg_match('/```json\s*(\{.*?\})\s*```/s', $ai_result, $matches);
        if (!empty($matches[1])) {
            $json_data = json_decode($matches[1], true);
            if ($json_data) {
                return $json_data;
            }
        }
        
        // Fallback: extract key metrics using regex
        $parsed = [
            'overall_confidence' => self::extractValue($ai_result, 'overall.confidence|confidence.score', 'N/A'),
            'authenticity_score' => self::extractValue($ai_result, 'authenticity.score|authenticity', 'N/A'),
            'quality_score' => self::extractValue($ai_result, 'quality.score|quality', 'N/A'),
            'risk_level' => self::extractValue($ai_result, 'risk.level|risk', 'Unknown'),
            'recommendation' => self::extractValue($ai_result, 'recommendation|action', 'Review Required'),
            'findings' => self::extractSection($ai_result, 'findings|analysis|detailed'),
            'red_flags' => self::extractRedFlags($ai_result),
            'raw_content' => $ai_result
        ];
        
        return $parsed;
    }
    
    /**
     * Extract numerical value from text
     */
    private static function extractValue($text, $patterns, $default) {
        $pattern_list = explode('|', $patterns);
        foreach ($pattern_list as $pattern) {
            if (preg_match('/(' . preg_quote($pattern, '/') . ').*?(\d+)%?/i', $text, $matches)) {
                return $matches[2];
            }
        }
        return $default;
    }
    
    /**
     * Extract text section
     */
    private static function extractSection($text, $patterns) {
        $pattern_list = explode('|', $patterns);
        foreach ($pattern_list as $pattern) {
            if (preg_match('/(' . preg_quote($pattern, '/') . ').*?\n(.*?)(?=\n[A-Z]|\n===|$)/is', $text, $matches)) {
                return trim($matches[2]);
            }
        }
        return '';
    }
    
    /**
     * Extract red flags/warnings
     */
    private static function extractRedFlags($text) {
        $flags = [];
        if (preg_match_all('/(?:⚠|warning|red flag|concern).*?([^\n]+)/i', $text, $matches)) {
            $flags = array_map('trim', $matches[1]);
        }
        return $flags;
    }
    
    /**
     * Generate HTML display for AI result
     */
    static function generateHTMLDisplay($ai_result) {
        $parsed = self::parseAIResult($ai_result);
        
        if (!$parsed) {
            return '<div class="alert alert-warning">No AI validation data available</div>';
        }
        
        $confidence = $parsed['overall_confidence'] ?? 'N/A';
        $risk_level = $parsed['risk_level'] ?? 'Unknown';
        $recommendation = $parsed['recommendation'] ?? 'Review Required';
        
        // Determine color scheme based on confidence and risk
        $confidence_class = self::getConfidenceClass($confidence);
        $risk_class = self::getRiskClass($risk_level);
        $recommendation_class = self::getRecommendationClass($recommendation);
        
        $html = '<div class="ai-validation-display">';
        
        // Header with overall assessment
        $html .= '<div class="row mb-3">';
        $html .= '<div class="col-md-4">';
        $html .= '<div class="card text-center ' . $confidence_class . '">';
        $html .= '<div class="card-body">';
        $html .= '<h5 class="card-title">Confidence</h5>';
        $html .= '<h2>' . $confidence . '%</h2>';
        $html .= '</div></div></div>';
        
        $html .= '<div class="col-md-4">';
        $html .= '<div class="card text-center ' . $risk_class . '">';
        $html .= '<div class="card-body">';
        $html .= '<h5 class="card-title">Risk Level</h5>';
        $html .= '<h2>' . strtoupper($risk_level) . '</h2>';
        $html .= '</div></div></div>';
        
        $html .= '<div class="col-md-4">';
        $html .= '<div class="card text-center ' . $recommendation_class . '">';
        $html .= '<div class="card-body">';
        $html .= '<h5 class="card-title">Recommendation</h5>';
        $html .= '<h2>' . strtoupper($recommendation) . '</h2>';
        $html .= '</div></div></div>';
        $html .= '</div>';
        
        // Detailed scores
        if (isset($parsed['authenticity_score']) || isset($parsed['quality_score'])) {
            $html .= '<div class="row mb-3">';
            if (isset($parsed['authenticity_score'])) {
                $html .= '<div class="col-md-6">';
                $html .= '<div class="progress mb-2">';
                $html .= '<div class="progress-bar" style="width: ' . $parsed['authenticity_score'] . '%"></div>';
                $html .= '</div>';
                $html .= '<small>Authenticity: ' . $parsed['authenticity_score'] . '%</small>';
                $html .= '</div>';
            }
            if (isset($parsed['quality_score'])) {
                $html .= '<div class="col-md-6">';
                $html .= '<div class="progress mb-2">';
                $html .= '<div class="progress-bar bg-info" style="width: ' . $parsed['quality_score'] . '%"></div>';
                $html .= '</div>';
                $html .= '<small>Quality: ' . $parsed['quality_score'] . '%</small>';
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        
        // Red flags
        if (!empty($parsed['red_flags'])) {
            $html .= '<div class="alert alert-warning">';
            $html .= '<h6><i class="fas fa-exclamation-triangle"></i> Attention Required:</h6>';
            $html .= '<ul class="mb-0">';
            foreach ($parsed['red_flags'] as $flag) {
                $html .= '<li>' . htmlspecialchars($flag) . '</li>';
            }
            $html .= '</ul></div>';
        }
        
        // Detailed findings
        if (!empty($parsed['findings'])) {
            $html .= '<div class="mt-3">';
            $html .= '<h6>Detailed Analysis:</h6>';
            $html .= '<div class="bg-light p-3 rounded">';
            $html .= '<pre style="white-space: pre-wrap; margin: 0;">' . htmlspecialchars($parsed['findings']) . '</pre>';
            $html .= '</div></div>';
        }
        
        // Raw content toggle
        $html .= '<div class="mt-3">';
        $html .= '<button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#rawContent">';
        $html .= '<i class="fas fa-code"></i> View Raw Report';
        $html .= '</button>';
        $html .= '<div class="collapse mt-2" id="rawContent">';
        $html .= '<div class="bg-dark text-light p-3 rounded">';
        $html .= '<pre style="margin: 0; font-size: 0.85em;">' . htmlspecialchars($parsed['raw_content']) . '</pre>';
        $html .= '</div></div></div>';
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Get CSS class for confidence level
     */
    private static function getConfidenceClass($confidence) {
        if (is_numeric($confidence)) {
            if ($confidence >= 80) return 'border-success text-success';
            if ($confidence >= 60) return 'border-warning text-warning';
            return 'border-danger text-danger';
        }
        return 'border-secondary text-secondary';
    }
    
    /**
     * Get CSS class for risk level
     */
    private static function getRiskClass($risk) {
        switch (strtoupper($risk)) {
            case 'LOW': return 'border-success text-success';
            case 'MEDIUM': return 'border-warning text-warning';
            case 'HIGH': return 'border-danger text-danger';
            default: return 'border-secondary text-secondary';
        }
    }
    
    /**
     * Get CSS class for recommendation
     */
    private static function getRecommendationClass($recommendation) {
        switch (strtoupper($recommendation)) {
            case 'APPROVE': return 'border-success text-success';
            case 'REVIEW': return 'border-warning text-warning';
            case 'REJECT': return 'border-danger text-danger';
            default: return 'border-secondary text-secondary';
        }
    }
}

// API endpoint handling
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['ai_result'])) {
            throw new Exception('No AI result provided');
        }
        
        $ai_result = $input['ai_result'];
        $upload_id = $input['upload_id'] ?? '';
        
        // Generate HTML display
        $html = AIValidationViewer::generateHTMLDisplay($ai_result);
        
        echo json_encode([
            'success' => true,
            'html' => $html,
            'upload_id' => $upload_id
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
    
    exit;
}
?>
}