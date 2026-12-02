/**
 * TVBox 接口编辑器 —— 后端地址配置
 *
 * 留空：使用同目录下的 TVBox接口编辑器.php（推荐，整站放同一 PHP 主机）
 *
 * 前端与后端分离时（例如前端放 GitHub Pages、后端放 PHP 虚拟主机）：
 *   window.TVBOX_API_BASE = "https://你的域名/TVBox接口编辑器.php?action=";
 * 注意结尾必须带 "?action="，且后端已允许跨域（本项目 PHP 已带 CORS 头）。
 */
window.TVBOX_API_BASE = "";
