<?php

namespace App\Helpers;

class FuzzyMatcher
{
    /**
     * Find closest match using similarity algorithm
     * 
     * @param string $input The input string to match
     * @param array $options List of valid options
     * @param float $threshold Minimum similarity threshold (0-1)
     * @return array ['match' => string|null, 'confidence' => float, 'score' => float]
     */
    public static function findClosest($input, $options, $threshold = 0.7)
    {
        $input = strtolower(trim($input));
        
        if (empty($input) || empty($options)) {
            return ['match' => null, 'confidence' => 0, 'score' => 0];
        }
        
        $bestMatch = null;
        $bestScore = 0;
        
        foreach ($options as $option) {
            $optionLower = strtolower(trim($option));
            
            // Skip empty options
            if (empty($optionLower)) {
                continue;
            }
            
            // Exact match
            if ($input === $optionLower) {
                return ['match' => $option, 'confidence' => 1.0, 'score' => 1.0];
            }
            
            // Calculate similarity using similar_text
            similar_text($input, $optionLower, $percent);
            $similarity = $percent / 100;
            
            // Also calculate Levenshtein distance for better accuracy
            $lev = levenshtein($input, $optionLower);
            $maxLen = max(strlen($input), strlen($optionLower));
            $levSimilarity = 1 - ($lev / $maxLen);
            
            // Combined score (weighted average)
            $score = ($similarity * 0.6) + ($levSimilarity * 0.4);
            
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $option;
            }
        }
        
        // Only return if score meets threshold
        if ($bestScore >= $threshold) {
            return [
                'match' => $bestMatch,
                'confidence' => $bestScore,
                'score' => $bestScore
            ];
        }
        
        return ['match' => null, 'confidence' => 0, 'score' => $bestScore];
    }
    
    /**
     * Check if input is an exact match
     */
    public static function exactMatch($input, $options)
    {
        $input = strtolower(trim($input));
        
        foreach ($options as $option) {
            if (strtolower(trim($option)) === $input) {
                return true;
            }
        }
        
        return false;
    }
}
