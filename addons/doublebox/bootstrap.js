require.config({
        paths: {
            'doublebox': '../addons/doublebox/js/doublebox-bootstrap',
        },
        shim: {
            'doublebox': {
                deps: ["css!../addons/doublebox/css/doublebox-bootstrap.css"]
            }
        }
    });
    require(['form'], function (Form) {
        var _bindevent = Form.events.bindevent;
        Form.events.bindevent = function (form) {
            _bindevent.apply(this, [form]);
            try {
                //绑定summernote事件
                if ($(".doublebox", form).size() > 0) {
                    require(['doublebox'], function () {
                        var $doublebox = $('.doublebox', form);
                        var options = $doublebox.data();
                        $doublebox.height(options.height ? options.height : 100);
                        var url = $doublebox.data('source');
                        var value = $doublebox.data('value').toString();
                        var keyField = $doublebox.data('primary-key') ? $doublebox.data('primary-key') : 'id';
                        var showField = $doublebox.data('field') ? $doublebox.data('field') : 'name';
                        var arrayValue = [];
                        if (url !== '' && typeof (url) !== undefined && $.trim(url).length > 0) {
                            $.get(url, {
                                pageNumber:1,
                                pageSize:99999,
                                showField: showField,
                                keyField: keyField
                            }, function (data) {
                                if (value !== '' && typeof (value) !== undefined && $.trim(value).length > 0) {
                                    value = value.split(',');
                                    $.each(value, function (key, val) {
                                        for (let i = 0; i < data.list.length; i++) {
                                            var element = data.list[i];
                                            if (element[keyField].toString() === val.toString()) {
                                                arrayValue.push(element);
                                                data.list.splice(i--, 1);
                                            }
                                        }
                                    });
                                }
                                var defaults = {
                                    nonSelectedListLabel: '',
                                    selectedListLabel: '',
                                    filterTextClear: "显示全部",
                                    filterPlaceHolder: "过滤",
                                    moveSelectedLabel: "添加选中",
                                    moveAllLabel: "添加所有",
                                    removeSelectedLabel: "移除选中",
                                    removeAllLabel: "移除所有",
                                    preserveSelectionOnMove: 'moved',
                                    moveOnSelect: true,
                                    nonSelectedList: data.list,
                                    selectedList: arrayValue,
                                    optionValue: keyField,
                                    optionText: showField,
                                    doubleMove: true
                                };
                                var options = $.extend(defaults, options);
                                $doublebox.doublebox(options);
                            })
                        }
                    });
                }
            } catch (e) {}
        };
    });