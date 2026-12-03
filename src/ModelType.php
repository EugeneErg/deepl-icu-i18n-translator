<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

/**
 * Which DeepL model translates: the next-generation one (quality_optimized), the classic one
 * (latency_optimized), or the next-generation one where the language pair has it.
 */
enum ModelType: string
{
    case QualityOptimized = 'quality_optimized';
    case PreferQualityOptimized = 'prefer_quality_optimized';
    case LatencyOptimized = 'latency_optimized';
}
