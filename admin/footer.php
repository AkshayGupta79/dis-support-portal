
<footer class="footer">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-sm-6">
                            <script>document.write(new Date().getFullYear())</script> © Domain Name 
                        </div>
                        <div class="col-sm-6">
                        </div>
                    </div>
                </div>
            </footer>
        </div>
        <!-- end main content-->

    </div>
    <!-- END layout-wrapper -->



    <!--start back-to-top-->
    <button onclick="topFunction()" class="btn btn-danger btn-icon" id="back-to-top">
        <i class="ri-arrow-up-line"></i>
    </button>
    <!--end back-to-top-->

    <!--preloader-->
    <div id="preloader">
        <div id="status">
            <div class="spinner-border text-primary avatar-sm" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    </div>

   

  
   <!-- JAVASCRIPT -->
   <script src="https://code.jquery.com/jquery-3.6.0.min.js" integrity="sha256-/xUj+3OJU5yExlq6GSYGSHk7tPXikynS7ogEvDej/m4=" crossorigin="anonymous"></script>
   <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
   <script src="assets/libs/simplebar/simplebar.min.js"></script>
   <script src="assets/libs/feather-icons/feather.min.js"></script>
   <script src="assets/js/pages/plugins/lord-icon-2.1.0.js"></script>
   <script src="assets/libs/node-waves/waves.min.js"></script>
   <script src="assets/js/plugins.js"></script>


   <!--datatable js-->
   <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
   <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
   <script src="https://cdn.datatables.net/responsive/2.2.9/js/dataTables.responsive.min.js"></script>
   <script src="https://cdn.datatables.net/buttons/2.2.2/js/dataTables.buttons.min.js"></script>
   <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.print.min.js"></script>
   <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.html5.min.js"></script>
   <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
   <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
   <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>

   <script src="assets/js/pages/datatables.init.js"></script>
   <!-- App js -->
   <script src="assets/js/app.js"></script>

    <script type="text/javascript">
        CKEDITOR.replace('long_desc7'); 
        CKEDITOR.replace('long_desc6'); 
        CKEDITOR.replace('long_desc5'); 
        CKEDITOR.replace('long_desc4'); 
        CKEDITOR.replace('long_desc3'); 
        CKEDITOR.replace('long_desc2'); 
        CKEDITOR.replace('long_desc1'); 
        CKEDITOR.replace('long_desc'); 
        CKEDITOR.replace('long_des'); 
        CKEDITOR.replace('long_de'); 
        CKEDITOR.replace('long_d'); 
        CKEDITOR.replace('long'); 
    </script>

    <script>
        function get_sub_cat(){
            var category_id=jQuery('#category_id').val();
            jQuery.ajax({
                url:'get_sub_cat.php',
                type:'post',
                data:'category_id='+category_id,
                success:function(result){
                    jQuery('#sub_category_id').html(result);
                }
            });
        }
    </script>
   
</body>


</html>