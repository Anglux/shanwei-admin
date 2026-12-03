define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'task/index' + location.search,
                    add_url: 'task/add',
                    edit_url: 'task/edit',
                    del_url: 'task/del',
                    multi_url: 'task/multi',
                    import_url: 'task/import',
                    dragsort_url: 'ajax/weigh',
                    table: 'task',
                }
            });

            var table = $("#table");
            var roleMap = Config.roleMap;

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                fixedColumns: true,
                // pagination: false,
                escape: false,
                fixedRightNumber: 1,
                // commonSearch: false,
                search: false,
                searchFormVisible: true,
                columns: [
                    [
                        {checkbox: true},
                        {
                            field: 'id',
                            title: '<a href="javascript:;" class="btn btn-success btn-xs btn-toggle"><i class="fa fa-chevron-up"></i></a>',
                            operate: false,
                            width: 60,
                            formatter: Controller.api.formatter.subnode
                        },
                        {field: 'id', title: __('Id'), operate: false},
                        {field: 'collector_role_id', title: __('采集人员角色'), searchList: roleMap, formatter: function (value, row, index) {
                                if (row.collector_search == 1) {
                                    return '<span style="color: #ff6b6b;">' + row.collector_role_name + '</span>';
                                }
                                return row.collector_role_name;
                            }},
                        {field: 'collector_name', title: __('采集人员姓名'), operate: 'LIKE', formatter: function (value, row, index) {
                                // 暂无显示为黄色
                                return value ? value : '<span style="color: #f39c12;">暂无</span>';
                            }},

                        {field: 'project.category_id', title: __('一级项目分类'), searchList: Config.categoryList, formatter: Table.api.formatter.normal},
                        {field: 'project.sub_category_id', title: __('二级项目分类'), searchList: Config.subCategoryList, formatter: Table.api.formatter.normal},
                        {field: 'project.name', title: __('项目名称'), operate: 'LIKE'},
                        {field: 'province', title: __('省份'), operate: 'LIKE'},
                        {field: 'status', title: __('状态'), operate: false, searchList: Config.statusList, formatter: function (value, row, index) {
                                var colorArr = ["primary", "warning", "success"];
                                var custom = {};
                                if (typeof this.custom !== 'undefined') {
                                    custom = $.extend(custom, this.custom);
                                }
                                value = row[this.field] || value;
                                value = value == null || value.length === 0 ? '' : value.toString();
                                var keys = typeof this.searchList === 'object' ? Object.keys(this.searchList) : [];
                                var index = keys.indexOf(value);
                                var color = value && typeof custom[value] !== 'undefined' ? custom[value] : null;
                                var display = index > -1 ? this.searchList[value] : null;
                                var icon = typeof this.icon !== 'undefined' ? this.icon : null;
                                if (!color) {
                                    color = index > -1 && typeof colorArr[index] !== 'undefined' ? colorArr[index] : 'primary';
                                }
                                if (!display) {
                                    display = __(value.charAt(0).toUpperCase() + value.slice(1));
                                }
                                value = Fast.api.escape(value);
                                display = Fast.api.escape(display);
                                var html = '<span class="text-' + color + '">' + (icon ? '<i class="' + icon + '"></i> ' : '') + display + '</span>';
                                if (this.operate != false) {
                                    html = '<a href="javascript:;" class="searchit" data-toggle="tooltip" title="' + __('Click to search %s', display) + '" data-field="' + this.field + '" data-value="' + value + '">' + html + '</a>';
                                }
                                return html;
                            },},
                        {field: 'collection_time', title: __('采集时间'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'collection_address', title: __('采集地址'), operate: false},
                        {field: 'project.product_name', title: __('产品名称'), operate: false},
                        {field: 'weight', title: __('重量（Kg）'), operate: false},
                        {field: 'image', title: __('图片'), events: Table.api.events.image, formatter: Table.api.formatter.image, operate: false},
                        {field: 'remark', title: __('备注'), operate: false, table: table, class: 'autocontent', formatter: function (value, row, index) {
                                var width = this.width != undefined ? (this.width.toString().match(/^\d+$/) ? this.width + "px" : this.width) : "250px";
                                var hover = this.hover != undefined && this.hover ? "autocontent-hover" : "";
                                value = value || '/';
                                return "<div class='autocontent-item " + hover + "' style='white-space: nowrap; text-overflow:ellipsis; overflow: hidden; max-width:" + width + ";'>" + value + "</div>";
                            }},
                        {field: 'update_count', title: __('修改次数'), operate: false},
                        //【项目背景	【启动时间	【项目地址 【关键事件 【区块链证书编号
                        // {field: 'project.intro', title: __('项目背景'), operate: false, class: 'autocontent'},
                        // {field: 'project.start_time', title: __('启动时间'), operate: false, addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'project.address', title: __('项目地址'), operate: false, class: 'autocontent'},
                        // {field: 'project.events', title: __('关键事件'), operate: false, class: 'autocontent'},
                        {field: 'chain_time', title: __('上链时间'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'tx_id', title: __('区块链证书编号'), operate: false, table: table, class: 'autocontent', cellStyle: function () {
                            return {css: {
                                    "min-width": "50px",
                                    "max-width": "250px",
                                    "word-wrap": "break-word",
                                    // "word-break": "break-all",
                                    "white-space": "normal",
                                    "table-layout": "fixed"  // 重要：固定表格布局
                                }}}
                        },

                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: function (value, row, index) {
                                // if(Config.admin.id != 1){
                                //     return '';
                                // }
                                if (row.deletetime > 0){
                                    return '';
                                }
                                return Table.api.formatter.operate.call(this, value, row, index);
                            },
                            buttons: [
                                {
                                    name: 'download_chain',
                                    text: __('下载证书'),
                                    title: __('下载证书'),
                                    classname: 'btn btn-xs btn-default btn-magic btn-ajax',
                                    url: function (row) {
                                        return 'Toolchain_vid/downloadChain?task_id=' + row.id;
                                    },
                                    success: function (data, ret) {
                                        if (ret.code === 1) {
                                            // 创建隐藏的a标签进行下载
                                            var downloadLink = document.createElement('a');
                                            downloadLink.href = ret.data.url; // 假设返回数据中包含图片URL
                                            downloadLink.download = ret.data.filename || 'image.jpg'; // 设置下载文件名
                                            downloadLink.style.display = 'none';

                                            document.body.appendChild(downloadLink);
                                            downloadLink.click();
                                            document.body.removeChild(downloadLink);

                                            Layer.msg('图片下载成功');
                                        } else {
                                            Layer.alert(ret.msg);
                                        }
                                        // 如果需要阻止成功提示，则必须使用return false;
                                        // return false;
                                    },
                                    error: function (data, ret) {
                                        console.log(data, ret);
                                        Layer.alert(ret.msg);
                                        return false;
                                    }
                                },
                            ]
                        }
                    ]
                ],

            });

            //当内容渲染完成后
            table.on('post-body.bs.table', function (e, settings, json, xhr) {

                //显示隐藏子节点
                $(".btn-node-sub").off("click").on("click", function (e) {
                    console.log('点击了子节点btn-node-sub')
                    var status = $(this).data("shown") || $("a.btn[data-pid='" + $(this).data("id") + "']:visible").size() > 0 ? true : false;
                    $("a.btn[data-pid='" + $(this).data("id") + "']").each(function () {
                        $(this).closest("tr").toggle(!status);
                        if (!$(this).hasClass("disabled")) {
                            $(this).trigger("click");
                        }
                    });
                    $(this).data("shown", !status);
                    return false;
                });
            });

            //展开隐藏一级
            $(document.body).on("click", ".btn-toggle", function (e) {
                $("a.btn[data-id][data-pid][data-pid!=0].disabled").closest("tr").hide();
                var that = this;
                var show = $("i", that).hasClass("fa-chevron-down");
                $("i", that).toggleClass("fa-chevron-down", !show);
                $("i", that).toggleClass("fa-chevron-up", show);
                $("a.btn[data-id][data-pid][data-pid!=0]").closest("tr").toggle(show);
                $(".btn-node-sub[data-pid=0]").data("shown", show);
            });

            // $(document).ready(function () {
            //     // 存储当前桌号下拉框的 $select 元素
            //     let $deskSelect = null;
            //
            //     // 监听门店变化
            //     fa.event.emitter.on('category:changed', function (shopId) {
            //         // 获取桌号的下拉框元素
            //         // 注意：FastAdmin 搜索框的 name 是字段名 + _search
            //         $deskSelect = $("select[name='project_sub_category_name_search']");
            //
            //         if (!shopId) {
            //             // 门店清空，桌号也清空
            //             $deskSelect.empty().append('<option value="">请选择桌号</option>').trigger('change');
            //             return;
            //         }
            //
            //         // 显示 loading
            //         $deskSelect.empty().append('<option value="">加载中...</option>').trigger('change');
            //
            //         // 请求该门店下的桌号
            //         $.get(Fast.api.fixurl('category/getListByPid'), { shop_id: shopId }, function (res) {
            //             if (res.code === 1) {
            //                 // ✅ 确保传给模板的是 { list: [...] }
            //                 let html = Template('group_model_tpl', {
            //                     list: res.data.list || []  // 即使为空也传 []
            //                 });
            //                 $deskSelect.empty().append(html).trigger('change');
            //             } else {
            //                 let html = Template('group_model_tpl', { list: [] });
            //                 $deskSelect.empty().append(html).trigger('change');
            //             }
            //         });
            //
            //     });
            //
            //     // 💡 页面首次加载时，如果已有门店值，也触发一次
            //     let $shopSelect = $("select[name='project_sub_category_name_search']");
            //     if ($shopSelect.length && $shopSelect.val()) {
            //         fa.event.emitter.emit('category:changed', $shopSelect.val());
            //     }
            // });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        add: function () {
            Controller.api.bindevent();
        },
        edit: function () {
            Controller.api.bindevent();
        },
        api: {
            formatter: {
                url: function (value, row, index) {
                    return '<div class="input-group input-group-sm" style="width:250px;"><input type="text" class="form-control input-sm" value="' + value + '"><span class="input-group-btn input-group-sm"><a href="' + value + '" target="_blank" class="btn btn-default btn-sm"><i class="fa fa-link"></i></a></span></div>';
                },
                input: function (value, row, index) {
                    value = value == null || value.length === 0 ? '' : value.toString();
                    return '<input type="text" class="form-control input-sm text-sort" data-id="' + row.id + '" value="' + value + '">';
                },
                subnode: function (value, row, index) {

                    return '<a href="javascript:;" ' +
                        'data-toggle="tooltip" ' +
                        'title="' + __('Toggle sub menu') + '" ' +
                        'data-id="' + row.id + '" ' +
                        'data-pid="' + row.pid + '" ' +
                        'data-deletetime="' + row.deletetime + '" ' +
                        'data-collector_search="' + row.collector_search + '" ' +
                        'class="btn btn-xs '
                        + (row.haschild == 1 || row.ismenu == 1 ? 'btn-success' : 'btn-default disabled') + ' btn-node-sub"><i class="fa fa-' + (row.haschild == 1 || row.ismenu == 1 ? 'sitemap' : 'list') + '"></i></a>';
                }
            },
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});
