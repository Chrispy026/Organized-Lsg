<?php
/* footer.php – closes the layout opened by header.php. Visitors also get the site footer. */
$withSidebar = $withSidebar ?? false;
if ($withSidebar): ?>
        </div><!-- /.content -->
    </div><!-- /.shell -->
<?php else: ?>
        <footer class="site-footer">
            <div class="foot-grid">
                <div>
                    <h3>OrganizED</h3>
                    <p>Digital Records and Workflow Management System of the College of Education Local Student Government.</p>
                </div>
                <div>
                    <h3>Contact</h3>
                    <ul class="foot-list">
                        <li><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg> <span class="blank">CedLsg@gmail.com</span></li>
                        <li><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg> <span class="blank">+1234567890</span></li>
                        <li><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg> <span class="blank">CED Office, Ampayon 1234</span></li>
                    </ul>
                </div>
                <div>
                    <h3>Follow us</h3>
                    <ul class="foot-social">
                        <!-- Put the real links in the href="#" parts. -->
                        <li><a href="#" aria-label="Facebook page (add link)"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"/></svg></a></li>
                        <li><a href="#" aria-label="Instagram (add link)"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/></svg></a></li>
                        <li><a href="#" aria-label="Email (add link)"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></a></li>
                    </ul>
                </div>
            </div>
            <p class="foot-credits"><span class="blank">Developed by Loraleigh M. Jovita, Kezziah Lierel L. Jarlos, Christian Jade E. Lapinid · Adviser: Elbert Moyon · CSC 106 · 2026</span></p>
        </footer>
    </div><!-- /.content -->
<?php endif; ?>
<script src="script.js"></script>
</body>
</html>
