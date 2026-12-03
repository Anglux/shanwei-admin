<?php

namespace app\common\library;

class ChainImage
{
    /**
     * 在背景图片上添加文字生成新图片
     * @param string $backgroundPath 背景图片路径
     * @param array $texts 文字配置数组
     * @param string $outputPath 输出图片路径
     * @return bool|string 成功返回输出路径，失败返回false
     */
    public static function addTextToImage($backgroundPath, $texts, $outputPath = null)
    {
        try {
            // 检查文件是否存在
            if (!file_exists($backgroundPath)) {
                throw new \Exception("背景图片不存在: " . $backgroundPath);
            }

            // 获取图片信息
            $imageInfo = getimagesize($backgroundPath);
            if (!$imageInfo) {
                throw new \Exception("无法读取图片信息");
            }

            // 根据图片类型创建图像资源
            switch ($imageInfo[2]) {
                case IMAGETYPE_JPEG:
                    $image = imagecreatefromjpeg($backgroundPath);
                    break;
                case IMAGETYPE_PNG:
                    $image = imagecreatefrompng($backgroundPath);
                    imagealphablending($image, true);
                    imagesavealpha($image, true);
                    break;
                case IMAGETYPE_GIF:
                    $image = imagecreatefromgif($backgroundPath);
                    break;
                default:
                    throw new \Exception("不支持的图片格式");
            }

            if (!$image) {
                throw new \Exception("无法创建图像资源");
            }

            // 设置默认字体文件
            $defaultFontFile = ROOT_PATH . 'public/static/fonts/simhei.ttf';
            if (!file_exists($defaultFontFile)) {
                $defaultFontFile = self::getSystemChineseFont();
            }

            // 添加文字到图片
            foreach ($texts as $textConfig) {
                // 检查是否需要自动换行
                $maxWidth = $textConfig['max_width'] ?? null;
                $lineHeight = $textConfig['line_height'] ?? 1.5; // 行高倍数

                if ($maxWidth && !empty($textConfig['text'])) {
                    // 有最大宽度限制，进行自动换行
                    self::addTextWithWrap($image, $textConfig, $defaultFontFile, $imageInfo, $maxWidth, $lineHeight);
                } else {
                    // 单行文字
                    self::addSingleText($image, $textConfig, $defaultFontFile, $imageInfo);
                }
            }

            // 生成输出路径
            if ($outputPath === null) {
                $outputDir = ROOT_PATH . 'public/chain/images/' . date('Ymd') . '/';
                if (!is_dir($outputDir)) {
                    mkdir($outputDir, 0755, true);
                }
                $outputPath = $outputDir . 'output_' . time() . '.jpg';
            }

            // 保存图片
            $result = false;
            switch ($imageInfo[2]) {
                case IMAGETYPE_JPEG:
                    $result = imagejpeg($image, $outputPath, 90);
                    break;
                case IMAGETYPE_PNG:
                    $result = imagepng($image, $outputPath, 9);
                    break;
                case IMAGETYPE_GIF:
                    $result = imagegif($image, $outputPath);
                    break;
            }

            imagedestroy($image);

            if ($result) {
                return $outputPath;
            } else {
                throw new \Exception("图片保存失败");
            }

        } catch (\Exception $e) {
            \think\Log::error('图片处理错误: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 添加单行文字到图片
     */
    private static function addSingleText(&$image, $config, $defaultFontFile, $imageInfo)
    {
        $text = $config['text'] ?? '';
        $x = $config['x'] ?? 10;
        $y = $config['y'] ?? 10;
        $fontSize = $config['font_size'] ?? 16;
        $fontFile = $config['font_file'] ?? $defaultFontFile;
        $colorConfig = $config['color'] ?? [0, 0, 0];

        $text = mb_convert_encoding($text, 'UTF-8', 'auto');

        if (is_array($colorConfig) && count($colorConfig) >= 3) {
            $color = imagecolorallocate($image, $colorConfig[0], $colorConfig[1], $colorConfig[2]);
        } else {
            $color = imagecolorallocate($image, 0, 0, 0);
        }

        if (file_exists($fontFile)) {
            $adjustedY = $y + $fontSize;
            imagettftext($image, $fontSize, 0, $x, $adjustedY, $color, $fontFile, $text);
        } else {
            throw new \Exception("字体文件不存在: " . $fontFile);
        }
    }

    /**
     * 添加自动换行的文字
     */
    private static function addTextWithWrap(&$image, $config, $defaultFontFile, $imageInfo, $maxWidth, $lineHeight = 1.5)
    {
        $text = $config['text'] ?? '';
        $x = $config['x'] ?? 10;
        $y = $config['y'] ?? 10;
        $fontSize = $config['font_size'] ?? 16;
        $fontFile = $config['font_file'] ?? $defaultFontFile;
        $colorConfig = $config['color'] ?? [0, 0, 0];
        $maxLines = $config['max_lines'] ?? 0; // 最大行数，0表示不限制
        $breakOnPipe = $config['break_on_pipe'] ?? false; // 是否在 | 处强制换行
        $ellipsis = $config['ellipsis'] ?? true; // 超出是否省略号截断

        $text = mb_convert_encoding($text, 'UTF-8', 'auto');

        if (is_array($colorConfig) && count($colorConfig) >= 3) {
            $color = imagecolorallocate($image, $colorConfig[0], $colorConfig[1], $colorConfig[2]);
        } else {
            $color = imagecolorallocate($image, 0, 0, 0);
        }

        if (!file_exists($fontFile)) {
            throw new \Exception("字体文件不存在: " . $fontFile);
        }

        // 将文本分割成多行
        $lines = self::wrapText($text, $fontSize, $fontFile, $maxWidth, $breakOnPipe);

        // 限制最大行数
        if ($maxLines > 0 && count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            if ($ellipsis) {
                // 最后一行截断加省略号
                $lastLine = $lines[$maxLines - 1];
                $ellipsisStr = '...';
                while (true) {
                    $testLine = $lastLine . $ellipsisStr;
                    $bbox = imagettfbbox($fontSize, 0, $fontFile, $testLine);
                    if ($bbox[2] - $bbox[0] <= $maxWidth) {
                        $lines[$maxLines - 1] = $testLine;
                        break;
                    }
                    $lastLine = mb_substr($lastLine, 0, -1, 'UTF-8');
                    if (mb_strlen($lastLine, 'UTF-8') === 0) {
                        $lines[$maxLines - 1] = $ellipsisStr;
                        break;
                    }
                }
            }
        }

        // 计算行高
        $lineSpacing = $fontSize * $lineHeight;

        // 是否启用下标（<sub>2</sub>）解析
        $subscript = $config['subscript'] ?? false;

        // 逐行绘制文字
        foreach ($lines as $lineNumber => $line) {
            $currentY = $y + ($lineNumber * $lineSpacing) + $fontSize;
            if ($subscript && strpos($line, '<sub>') !== false) {
                self::drawLineWithSubscript($image, $line, $x, $currentY, $fontSize, $fontFile, $color);
            } else {
                imagettftext($image, $fontSize, 0, $x, $currentY, $color, $fontFile, $line);
            }
        }
    }

    /**
     * 绘制一行带 <sub>...</sub> 下标的文本
     * 下标用 0.6 倍字号，y 向下偏移 30% 行高
     */
    private static function drawLineWithSubscript($image, $line, $x, $baselineY, $fontSize, $fontFile, $color)
    {
        $parts = preg_split('/(<sub>.*?<\/sub>)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        $currentX = $x;
        $subSize = (int)round($fontSize * 0.6);
        $subBaselineY = $baselineY + (int)round($fontSize * 0.3);
        foreach ($parts as $part) {
            if ($part === '') continue;
            if (preg_match('/^<sub>(.*?)<\/sub>$/u', $part, $m)) {
                $subText = $m[1];
                imagettftext($image, $subSize, 0, $currentX, $subBaselineY, $color, $fontFile, $subText);
                $bbox = imagettfbbox($subSize, 0, $fontFile, $subText);
            } else {
                imagettftext($image, $fontSize, 0, $currentX, $baselineY, $color, $fontFile, $part);
                $bbox = imagettfbbox($fontSize, 0, $fontFile, $part);
            }
            $currentX += $bbox[2] - $bbox[0];
        }
    }

    /**
     * 文本自动换行处理
     * @param string $text 文本内容
     * @param int $fontSize 字号
     * @param string $fontFile 字体文件
     * @param int $maxWidth 最大宽度
     * @param bool $breakOnPipe 是否在 | 符号处强制换行
     */
    public static function wrapText($text, $fontSize, $fontFile, $maxWidth, $breakOnPipe = false)
    {
        $lines = [];

        // 保留原始文本（含 <sub> 标签）用于绘制，但宽度测量时去除标签
        $textForMeasure = preg_replace('/<sub>(.*?)<\/sub>/u', '$1', $text);

        // 如果需要在 | 处强制换行，先按 | 分割（同时支持全角 ｜ 和半角 |）
        if ($breakOnPipe) {
            $normalized = preg_replace('/[｜|]/u', '|', $text);
            $normalizedMeasure = preg_replace('/[｜|]/u', '|', $textForMeasure);
            $segmentsDraw = explode('|', $normalized);
            $segmentsMeasure = explode('|', $normalizedMeasure);
            $segments = array_map(function ($draw, $measure) {
                return ['draw' => $draw, 'measure' => $measure];
            }, $segmentsDraw, $segmentsMeasure);
        } else {
            $segments = [['draw' => $text, 'measure' => $textForMeasure]];
        }

        foreach ($segments as $segmentPair) {
            $segment = $segmentPair['draw'];
            $segment = trim($segment);
            if ($segment === '' && $breakOnPipe) {
                continue;
            }

            // 含 <sub>...</sub> 标签：用 U+E000 私有区字符作为占位符（宽度为 0），
            // 避免 <sub>/</sub> 被切碎、最终输出还原为完整 <sub>...</sub>
            $subMap = [];
            $segmentWrap = $segment;
            if (strpos($segment, '<sub>') !== false) {
                $segmentWrap = preg_replace_callback(
                    '/<sub>(.*?)<\/sub>/u',
                    function ($m) use (&$subMap) {
                        $placeholder = mb_chr(0xE000 + count($subMap), 'UTF-8');
                        $subMap[$placeholder] = $m[0];
                        return $placeholder;
                    },
                    $segment
                );
            }

            $currentLine = '';
            $characters = preg_split('//u', $segmentWrap, -1, PREG_SPLIT_NO_EMPTY);

            foreach ($characters as $char) {
                $testLine = $currentLine . $char;
                $bbox = imagettfbbox($fontSize, 0, $fontFile, $testLine);
                $width = $bbox[2] - $bbox[0];

                if ($width <= $maxWidth) {
                    $currentLine .= $char;
                } else {
                    if (!empty($currentLine)) {
                        $lines[] = str_replace(array_keys($subMap), array_values($subMap), $currentLine);
                    }
                    $currentLine = $char;
                }
            }

            if (!empty($currentLine)) {
                $lines[] = str_replace(array_keys($subMap), array_values($subMap), $currentLine);
            }
        }

        return $lines;
    }

    /**
     * 获取系统中文字体文件
     */
    private static function getSystemChineseFont()
    {

        return ROOT_PATH . 'public/assets/fonts/SIMYOU.TTF';
    }

    /**
     * 获取可用字体列表
     */
    public static function getAvailableFonts()
    {
        $fontDir = ROOT_PATH . 'public/assets/fonts/';
        $fonts = [];

        if (is_dir($fontDir)) {
            $files = scandir($fontDir);
            foreach ($files as $file) {
                if (preg_match('/\.(ttf|otf|ttc)$/i', $file)) {
                    $fonts[] = $fontDir . $file;
                }
            }
        }

        return $fonts;
    }
}