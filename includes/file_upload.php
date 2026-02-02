<?php
/**
 * Secure File Upload Handler
 * 
 * Usage:
 * $uploader = new SecureFileUpload();
 * $result = $uploader->upload($_FILES['file'], 'participants');
 */

class SecureFileUpload {
    private $maxFileSize;
    private $allowedTypes;
    private $allowedMimeTypes;
    private $uploadBaseDir;
    
    public function __construct($uploadBaseDir = '../uploads/') {
        $this->uploadBaseDir = rtrim($uploadBaseDir, '/') . '/';
        $this->maxFileSize = 10 * 1024 * 1024; // 10MB default
        $this->allowedTypes = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv'];
        $this->allowedMimeTypes = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/csv'
        ];
    }
    
    /**
     * Upload a single file
     * @param array $file $_FILES array element
     * @param string $subdirectory Subdirectory within uploads/
     * @param string $prefix Optional filename prefix
     * @return array ['success' => bool, 'filename' => string, 'path' => string, 'error' => string]
     */
    public function upload($file, $subdirectory = '', $prefix = '') {
        $result = [
            'success' => false,
            'filename' => '',
            'path' => '',
            'error' => ''
        ];
        
        // Check if file was uploaded
        if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
            $result['error'] = $this->getUploadError($file['error'] ?? UPLOAD_ERR_NO_FILE);
            return $result;
        }
        
        // Validate file size
        if ($file['size'] > $this->maxFileSize) {
            $result['error'] = 'File size exceeds maximum allowed size of ' . ($this->maxFileSize / 1024 / 1024) . 'MB';
            return $result;
        }
        
        // Get file extension
        $originalName = basename($file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        
        // Validate file extension
        if (!in_array($extension, $this->allowedTypes)) {
            $result['error'] = 'File type not allowed. Allowed types: ' . implode(', ', $this->allowedTypes);
            return $result;
        }
        
        // Validate MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mimeType, $this->allowedMimeTypes)) {
            $result['error'] = 'Invalid file type detected.';
            return $result;
        }
        
        // Validate file content (basic check for images)
        if (in_array($extension, ['jpg', 'jpeg', 'png'])) {
            $imageInfo = @getimagesize($file['tmp_name']);
            if ($imageInfo === false) {
                $result['error'] = 'Invalid image file.';
                return $result;
            }
        }
        
        // Create upload directory
        $uploadDir = $this->uploadBaseDir . trim($subdirectory, '/') . '/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                $result['error'] = 'Failed to create upload directory.';
                return $result;
            }
        }
        
        // Generate unique filename
        $uniqueName = ($prefix ? $prefix . '_' : '') . time() . '_' . uniqid() . '.' . $extension;
        $destination = $uploadDir . $uniqueName;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            $result['error'] = 'Failed to save uploaded file.';
            return $result;
        }
        
        // Set secure permissions
        chmod($destination, 0644);
        
        $result['success'] = true;
        $result['filename'] = $uniqueName;
        $result['path'] = $destination;
        $result['original_name'] = $originalName;
        $result['size'] = $file['size'];
        $result['mime_type'] = $mimeType;
        
        return $result;
    }
    
    /**
     * Upload multiple files
     * @param array $files $_FILES array
     * @param string $subdirectory
     * @param string $prefix
     * @return array Array of upload results
     */
    public function uploadMultiple($files, $subdirectory = '', $prefix = '') {
        $results = [];
        
        if (!isset($files['name']) || !is_array($files['name'])) {
            return $results;
        }
        
        foreach ($files['name'] as $key => $name) {
            $file = [
                'name' => $files['name'][$key],
                'type' => $files['type'][$key],
                'tmp_name' => $files['tmp_name'][$key],
                'error' => $files['error'][$key],
                'size' => $files['size'][$key]
            ];
            
            $results[] = $this->upload($file, $subdirectory, $prefix);
        }
        
        return $results;
    }
    
    /**
     * Get upload error message
     * @param int $errorCode
     * @return string
     */
    private function getUploadError($errorCode) {
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'File size exceeds maximum allowed size.';
            case UPLOAD_ERR_PARTIAL:
                return 'File was only partially uploaded.';
            case UPLOAD_ERR_NO_FILE:
                return 'No file was uploaded.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Missing temporary folder.';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Failed to write file to disk.';
            case UPLOAD_ERR_EXTENSION:
                return 'File upload stopped by extension.';
            default:
                return 'Unknown upload error.';
        }
    }
    
    /**
     * Set maximum file size
     * @param int $bytes
     */
    public function setMaxFileSize($bytes) {
        $this->maxFileSize = $bytes;
    }
    
    /**
     * Set allowed file types
     * @param array $types
     */
    public function setAllowedTypes($types) {
        $this->allowedTypes = $types;
    }
    
    /**
     * Delete uploaded file
     * @param string $filepath
     * @return bool
     */
    public function delete($filepath) {
        if (file_exists($filepath) && is_file($filepath)) {
            return unlink($filepath);
        }
        return false;
    }
}
