<?php

namespace app\admin\service;

use think\Db;
use think\Cache;

/**
 * 权限服务类
 * 处理所有权限相关的业务逻辑
 */
class PermissionService
{
    private $auth;
    private $cache = [];
    private $cacheTime = 300; // 5分钟缓存
    
    public function __construct($auth)
    {
        $this->auth = $auth;
    }
    
    /**
     * 判断是否为超级管理员
     */
    public function isSuperAdmin()
    {
        if (!isset($this->cache['is_super_admin'])) {
            $this->cache['is_super_admin'] = $this->auth->isSuperAdmin();
        }
        return $this->cache['is_super_admin'];
    }
    
    /**
     * 获取管理员有权限的项目ID列表
     */
    public function getAuthorizedProjectIds($adminId = null)
    {
        if ($this->isSuperAdmin()) {
            return [];
        }
        
        $adminId = $adminId ?: $this->auth->id;
        $cacheKey = "admin_projects_{$adminId}";
        
        return Cache::remember($cacheKey, function() use ($adminId) {
            return Db::name('admin_project')
                ->where('admin_id', $adminId)
                ->column('project_id');
        }, $this->cacheTime);
    }
    
    /**
     * 获取管理员有权限的分类数据
     */
    public function getAuthorizedCategories()
    {
        if ($this->isSuperAdmin()) {
            return $this->getAllCategories();
        }
        
        $projectIds = $this->getAuthorizedProjectIds();
        if (empty($projectIds)) {
            return [];
        }
        
        $cacheKey = "admin_categories_{$this->auth->id}";
        
        return Cache::remember($cacheKey, function() use ($projectIds) {
            // 获取这些项目对应的主分类和子分类ID
            $categoryIds = Db::name('project')
                ->where('id', 'in', $projectIds)
                ->where('category_id', '>', 0)
                ->column('category_id');
                
            $subCategoryIds = Db::name('project')
                ->where('id', 'in', $projectIds)
                ->where('sub_category_id', '>', 0)
                ->column('sub_category_id');
            
            $allCategoryIds = array_unique(array_merge($categoryIds, $subCategoryIds));
            
            if (empty($allCategoryIds)) {
                return [];
            }
            
            return Db::name('category')
                ->where('id', 'in', $allCategoryIds)
                ->where('status', 'normal')
                ->field('id, pid, name')
                ->select();
        }, $this->cacheTime);
    }
    
    /**
     * 获取管理员有权限的角色数据
     */
    public function getAuthorizedRoles()
    {
        if ($this->isSuperAdmin()) {
            return $this->getAllRoles();
        }
        
        $projectIds = $this->getAuthorizedProjectIds();
        if (empty($projectIds)) {
            return [];
        }
        
        $cacheKey = "admin_roles_{$this->auth->id}";
        
        return Cache::remember($cacheKey, function() use ($projectIds) {
            // 获取这些项目中使用的角色ID
            $roleIds = Db::name('project_collector')
                ->where('project_id', 'in', $projectIds)
                ->where('role_id', '>', 0)
                ->group('role_id')
                ->column('role_id');
            
            if (empty($roleIds)) {
                return [];
            }
            
            return Db::name('role')
                ->where('id', 'in', $roleIds)
                ->field('id, name')
                ->select();
        }, $this->cacheTime);
    }
    
    /**
     * 获取管理员有权限的省份数据
     */
    public function getAuthorizedProvinces()
    {
        $cacheKey = "admin_provinces_{$this->auth->id}";
        
        return Cache::remember($cacheKey, function() {
            $query = Db::name('task')->alias('task')
                ->field('province_code AS value, province AS label')
                ->where('province_code', 'NOT NULL')
                ->where('province', 'NOT NULL')
                ->where('province_code', '<>', 0)
                ->where('province', '<>', '')
                ->group('province_code, province')
                ->order('province_code ASC');

            // 非超管添加权限限制
            if (!$this->isSuperAdmin()) {
                $query->join('admin_project ap', 'task.project_id = ap.project_id')
                    ->where('ap.admin_id', $this->auth->id);
            }

            return $query->select();
        }, $this->cacheTime);
    }
    
    /**
     * 获取所有分类数据（超级管理员）
     */
    private function getAllCategories()
    {
        return Db::name('category')
            ->where('status', 'normal')
            ->field('id, pid, name')
            ->select();
    }
    
    /**
     * 获取所有角色数据（超级管理员）
     */
    private function getAllRoles()
    {
        return Db::name('role')
            ->field('id, name')
            ->select();
    }
    
    /**
     * 获取当前管理员ID
     */
    public function getAdminId()
    {
        return $this->auth->id ?? null;
    }
    
    /**
     * 清理用户权限缓存
     */
    public function clearPermissionCache($adminId = null)
    {
        $adminId = $adminId ?: $this->getAdminId();
        
        if (empty($adminId)) {
            return;
        }
        
        $keys = [
            "admin_projects_{$adminId}",
            "admin_categories_{$adminId}",
            "admin_roles_{$adminId}",
            "admin_provinces_{$adminId}"
        ];
        
        foreach ($keys as $key) {
            Cache::delete($key);
        }
    }
}